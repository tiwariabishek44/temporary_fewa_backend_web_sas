<?php

namespace App\Services\Membership\Import;

use App\Models\AdminUser;
use App\Models\Member;
use App\Models\MembershipImportBatch;
use App\Services\Documents\RequirementService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;

class ImportDocumentUploadService
{
    public function __construct(
        private readonly RequirementService $requirements
    ) {}

    /**
     * Upload documents for a single imported member.
     *
     * @param  array<int, UploadedFile>  $documents  keyed by document_type_id
     */
    public function uploadDocumentsForMember(Member $member, array $documents, AdminUser $admin): void
    {
        $request = $member->latestMembershipRequest;

        if (! $request) {
            return;
        }

        foreach ($documents as $documentTypeId => $uploaded) {
            if (! $uploaded instanceof UploadedFile) {
                continue;
            }

            $directory = 'membership_requests/'.$request->id;
            $filename = str()->uuid().'.'.$uploaded->getClientOriginalExtension();
            $path = $uploaded->storeAs($directory, $filename, 'private');

            // Replace existing document of same type if present, or create new
            $existing = $request->documents()
                ->where('document_type_id', $documentTypeId)
                ->first();

            if ($existing) {
                $existing->update([
                    'filepath' => $path,
                    'original_name' => $uploaded->getClientOriginalName(),
                    'mime_type' => $uploaded->getMimeType(),
                    'filesize' => $uploaded->getSize(),
                    'status' => 'approved',
                    'verified_at' => now(),
                    'verified_by' => $admin->id,
                ]);
            } else {
                $request->documents()->create([
                    'document_type_id' => $documentTypeId,
                    'filepath' => $path,
                    'original_name' => $uploaded->getClientOriginalName(),
                    'mime_type' => $uploaded->getMimeType(),
                    'filesize' => $uploaded->getSize(),
                    'status' => 'approved',
                    'verified_at' => now(),
                    'verified_by' => $admin->id,
                ]);
            }
        }

        $this->refreshDocumentsPendingFlag($member);
    }

    /**
     * Check if all required documents have been uploaded and update the flag.
     */
    public function refreshDocumentsPendingFlag(Member $member): void
    {
        $member->refresh();
        $stillMissing = $member->hasMissingDocuments();

        // Only update if the flag value actually changes (avoid unnecessary writes)
        // Note: hasMissingDocuments() checks documents_pending first, so we need to
        // temporarily treat it as false to check actual document status
        $member->documents_pending = false;
        $stillMissing = $member->hasMissingDocuments();
        $member->documents_pending = $stillMissing;
        $member->save();
    }

    /**
     * Get members from a batch that still need documents.
     */
    public function pendingMembersForBatch(MembershipImportBatch $batch): Collection
    {
        return $batch->members()
            ->where('documents_pending', true)
            ->with(['user', 'membershipType', 'latestMembershipRequest.documents'])
            ->get();
    }

    /**
     * Get all members from a batch with their document status.
     */
    public function allMembersForBatch(MembershipImportBatch $batch, int $perPage = 20): \Illuminate\Contracts\Pagination\LengthAwarePaginator
    {
        return $batch->members()
            ->with(['user', 'membershipType', 'latestMembershipRequest.documents'])
            ->paginate($perPage);
    }

    /**
     * Get required document types for a member's membership type.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function requiredDocumentsForMember(Member $member): Collection
    {
        if (! $member->membership_type_id) {
            return collect();
        }

        return $this->requirements->activeRequirementsForMembershipType($member->membership_type_id);
    }
}
