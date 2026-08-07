<?php

namespace App\Services\Membership;

use App\Models\AdminUser;
use App\Models\File;
use App\Models\MemberDocument;
use App\Models\Membership;
use App\Models\MembershipRequest;
use App\Models\MembershipRequestDocument;

class MemberDocumentMigrationService
{
    private const VALID_STATUSES = ['pending', 'approved', 'rejected'];

    /**
     * Copy documents uploaded during the application phase
     * (membership_request_documents) into the active membership's
     * member_documents, carrying over their review status.
     *
     * Idempotent: a document type that already has a member_documents row
     * for the membership is skipped so member re-uploads are never clobbered.
     *
     * @return int Number of documents migrated.
     */
    public function migrate(MembershipRequest $request, Membership $membership, ?AdminUser $actor = null): int
    {
        $request->loadMissing('documents');

        $migrated = 0;

        foreach ($request->documents as $requestDocument) {
            if ($this->migrateDocument($requestDocument, $request, $membership, $actor)) {
                $migrated++;
            }
        }

        return $migrated;
    }

    private function migrateDocument(
        MembershipRequestDocument $requestDocument,
        MembershipRequest $request,
        Membership $membership,
        ?AdminUser $actor
    ): bool {
        if (! $requestDocument->document_type_id || ! $requestDocument->filepath) {
            return false;
        }

        $alreadyExists = MemberDocument::query()
            ->where('membership_id', $membership->id)
            ->where('document_type_id', $requestDocument->document_type_id)
            ->exists();

        if ($alreadyExists) {
            return false;
        }

        // Use firstOrCreate keyed on path (which has a UNIQUE constraint in `files`)
        // so that a re-run after a partial failure (File created, MemberDocument not)
        // does not throw a unique-constraint violation.
        $file = File::query()->firstOrCreate(
            ['path' => $requestDocument->filepath],
            [
                'disk' => 'private',
                // files.original_name is NOT NULL; fall back to the filename component
                // when membership_request_documents.original_name is null.
                'original_name' => $requestDocument->original_name ?? basename($requestDocument->filepath),
                'mime_type' => $requestDocument->mime_type ?? 'application/octet-stream',
                'size' => $requestDocument->filesize ?? 0,
                'scope' => 'private',
                'collection' => 'membership-documents',
                'created_by' => $actor?->id,
            ]
        );

        $status = in_array($requestDocument->status, self::VALID_STATUSES, true)
            ? $requestDocument->status
            : 'pending';

        MemberDocument::query()->create([
            'membership_id' => $membership->id,
            'document_type_id' => $requestDocument->document_type_id,
            'file_id' => $file->id,
            'status' => $status,
            'remarks_en' => $requestDocument->review_notes,
            'remarks_ne' => null,
            'uploaded_by' => $request->user_id,
            'reviewed_by' => $requestDocument->verified_by,
            'reviewed_at' => $requestDocument->verified_at,
        ]);

        return true;
    }
}
