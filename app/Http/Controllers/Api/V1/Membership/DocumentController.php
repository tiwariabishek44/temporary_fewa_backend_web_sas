<?php

namespace App\Http\Controllers\Api\V1\Membership;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Membership\StoreMemberDocumentRequest;
use App\Models\File;
use App\Models\MemberDocument;
use App\Models\Membership;
use App\Services\Documents\RequirementService;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DocumentController extends Controller
{
    public function __construct(private readonly RequirementService $requirements) {}

    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $member = $user?->member;

        if (! $member) {
            return ApiResponse::error('NOT_FOUND', __('Membership not found.'), [], 404);
        }

        $membership = $this->resolveMembership($member->memberships(), (int) $request->integer('membership_id'));

        if (! $membership) {
            return ApiResponse::error('NOT_FOUND', __('Membership not found.'), [], 404);
        }

        $requirements = $this->requirements
            ->requirementsForMembershipType($membership->membership_type_id)
            ->filter(fn (array $item) => $item['is_active'])
            ->values();

        $documents = $membership->memberDocuments()
            ->with(['documentType', 'file', 'membership.member'])
            ->get()
            ->keyBy(fn (MemberDocument $document) => $document->documentType?->id);

        $items = $requirements->map(function (array $requirement) use ($documents): array {
            /** @var MemberDocument|null $document */
            $document = $documents->get($requirement['document_type_id']);

            return [
                'id' => $document?->id,
                'document_type_id' => $requirement['document_type_id'],
                'code' => $requirement['code'],
                'name_en' => $requirement['name_en'],
                'name_ne' => $requirement['name_ne'],
                'requirement' => $requirement['requirement'],
                'notes_en' => $requirement['notes_en'],
                'notes_ne' => $requirement['notes_ne'],
                'status' => $document ? $document->status : 'not_uploaded',
                'file_id' => $document?->file_id,
                'file_url' => $document?->fileUrl(),
                'original_name' => $document?->file?->original_name,
                'uploaded_at' => optional($document?->created_at)->toIso8601String(),
                'reviewed_at' => optional($document?->reviewed_at)->toIso8601String(),
                'remarks_en' => $document?->remarks_en,
                'remarks_ne' => $document?->remarks_ne,
            ];
        })->values();

        return ApiResponse::success([
            'membership_id' => $membership->id,
            'membership_type_id' => $membership->membership_type_id,
            'documents' => $items,
        ]);
    }

    public function store(StoreMemberDocumentRequest $request): JsonResponse
    {
        $user = $request->user();
        $member = $user?->member;

        if (! $member) {
            return ApiResponse::error('NOT_FOUND', __('Membership not found.'), [], 404);
        }

        $data = $request->validated();

        $membership = $this->resolveMembership($member->memberships(), (int) ($data['membership_id'] ?? 0));

        if (! $membership) {
            return ApiResponse::error('NOT_FOUND', __('Membership not found.'), [], 404);
        }

        $requirements = $this->requirements
            ->activeRequirementsForMembershipType($membership->membership_type_id)
            ->keyBy('code');

        if (! $requirements->has($data['document_type_code'])) {
            return ApiResponse::error(
                'VALIDATION_ERROR',
                __('Invalid document selection.'),
                [
                    'document_type_code' => [__('Invalid document selection.')],
                ],
                422
            );
        }

        $requirement = $requirements->get($data['document_type_code']);

        /** @var File $file */
        $file = File::query()->findOrFail($data['file_id']);

        if ($file->scope !== 'private') {
            return ApiResponse::error(
                'VALIDATION_ERROR',
                __('Selected file must be private scope.'),
                [
                    'file_id' => [__('Selected file must be private scope.')],
                ],
                422
            );
        }

        /** @var MemberDocument $document */
        $document = MemberDocument::query()->updateOrCreate(
            [
                'membership_id' => $membership->id,
                'document_type_id' => $requirement['document_type_id'],
            ],
            [
                'file_id' => $file->id,
                'status' => 'pending',
                'remarks_en' => null,
                'remarks_ne' => null,
                'uploaded_by' => $user->id,
                'reviewed_by' => null,
                'reviewed_at' => null,
            ]
        );

        return ApiResponse::success([
            'document' => [
                'id' => $document->id,
                'code' => $requirement['code'],
                'status' => $document->status,
                'file_id' => $document->file_id,
                'original_name' => $document->file?->original_name,
            ],
        ], [], 201);
    }

    private function resolveMembership($membershipQuery, int $membershipId): ?Membership
    {
        if ($membershipId > 0) {
            return $membershipQuery
                ->with(['membershipType'])
                ->where('id', $membershipId)
                ->first();
        }

        return $membershipQuery
            ->with(['membershipType'])
            ->orderByDesc('term_start')
            ->first();
    }
}
