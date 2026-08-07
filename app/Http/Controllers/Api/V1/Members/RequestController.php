<?php

namespace App\Http\Controllers\Api\V1\Members;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\UploadMemberDocumentRequest;
use App\Models\MembershipRequestDocument;
use App\Services\Documents\RequirementService;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class RequestController extends Controller
{
    public function __construct(private readonly RequirementService $requirementService) {}

    public function showCurrent(): JsonResponse
    {
        $user = request()->user();

        $membershipRequest = $user?->membershipRequests()
            ->with(['documents.membershipRequest'])
            ->latest()
            ->first();

        if (! $membershipRequest) {
            return ApiResponse::success([
                'request' => null,
            ]);
        }

        $requirements = $this->requirementService
            ->activeRequirementsForMembershipType($membershipRequest->membership_type_id)
            ->keyBy('document_type_id');

        $documents = $requirements->map(function (array $requirement) use ($membershipRequest) {
            /** @var \App\Models\MembershipRequestDocument|null $document */
            $document = $membershipRequest->documents
                ->firstWhere('document_type_id', $requirement['document_type_id']);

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
                'file_url' => $document?->fileUrl(),
                'original_name' => $document?->original_name,
                'uploaded_at' => optional($document?->created_at)->toIso8601String(),
                'review_notes' => $document?->review_notes,
            ];
        })->values();

        $meta = [];

        if (request()->routeIs('api.v1.members.requests.current')) {
            $meta['deprecated_route'] = true;
            $meta['replacement'] = '/api/v1/membership/requests/current';
        }

        return ApiResponse::success([
            'request' => [
                'id' => $membershipRequest->id,
                'status' => $membershipRequest->status,
                'status_label' => __('membership.status.'.$membershipRequest->status),
                'payment_status' => $membershipRequest->payment_status,
                'needs_more_info_reason' => $membershipRequest->needs_more_info_reason,
                'submitted_at' => optional($membershipRequest->submitted_at)->toIso8601String(),
                'status_changed_at' => optional($membershipRequest->status_changed_at)->toIso8601String(),
                'awaiting_payment_at' => optional($membershipRequest->awaiting_payment_at)->toIso8601String(),
                'documents' => $documents,
            ],
        ], $meta);
    }

    public function uploadDocument(UploadMemberDocumentRequest $request): JsonResponse
    {
        $user = $request->user();

        $membershipRequest = $user?->membershipRequests()->latest()->firstOrFail();

        $requirements = $this->requirementService
            ->activeRequirementsForMembershipType($membershipRequest->membership_type_id)
            ->keyBy('code');

        $documentCode = (string) $request->string('document_type_code');

        if (! $requirements->has($documentCode)) {
            return ApiResponse::error(
                'VALIDATION_ERROR',
                __('Invalid document selection.'),
                [
                    'document_type_code' => [__('Invalid document selection.')],
                ],
                422
            );
        }

        $requirement = $requirements->get($documentCode);

        $file = $request->file('file');

        $directory = 'membership_requests/'.$membershipRequest->id;
        Storage::disk('private')->makeDirectory($directory);
        $filename = Str::uuid().'.'.$file->getClientOriginalExtension();
        $path = Storage::disk('private')->putFileAs($directory, $file, $filename);

        $document = MembershipRequestDocument::query()->updateOrCreate(
            [
                'membership_request_id' => $membershipRequest->id,
                'document_type_id' => $requirement['document_type_id'],
            ],
            [
                'filepath' => $path,
                'original_name' => $file->getClientOriginalName(),
                'mime_type' => $file->getMimeType(),
                'filesize' => $file->getSize(),
                'status' => 'pending',
                'review_notes' => null,
                'verified_at' => null,
                'verified_by' => null,
            ]
        );

        return ApiResponse::success([
            'document' => [
                'id' => $document->id,
                'code' => $requirement['code'],
                'status' => $document->status,
                'original_name' => $document->original_name,
            ],
        ]);
    }
}
