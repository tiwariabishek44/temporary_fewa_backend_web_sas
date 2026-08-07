<?php

namespace App\Http\Controllers\Api\V1\Membership;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\Membership\StoreMembershipRequestRequest;
use App\Http\Requests\Api\Membership\UpdateMembershipRequestRequest;
use App\Models\MembershipRequest;
use App\Services\Membership\CatalogService;
use App\Services\Membership\MembershipRequestService;
use App\Support\Api\ApiResponse;
use Illuminate\Contracts\Pagination\CursorPaginator;
use Illuminate\Http\JsonResponse;

class MembershipRequestController extends Controller
{
    public function __construct(
        private readonly MembershipRequestService $service,
        private readonly CatalogService $catalog
    ) {}

    public function index(): JsonResponse
    {
        $user = request()->user();
        $locale = request()->input('lang', app()->getLocale());
        $pageSize = (int) request()->integer('page_size', 15);
        $cursor = request()->query('cursor');

        /** @var CursorPaginator $paginator */
        $paginator = $user->membershipRequests()
            ->with(['membershipType', 'membershipType'])
            ->orderByDesc('created_at')
            ->cursorPaginate(
                perPage: max(1, min($pageSize, 50)),
                cursor: $cursor,
                cursorName: 'cursor'
            );

        $items = $paginator->getCollection()
            ->map(fn (MembershipRequest $request) => $this->transformRequest($request, $locale))
            ->values()
            ->all();

        return ApiResponse::paginated(
            ['items' => $items],
            $paginator,
            ['page_size' => $paginator->perPage()]
        );
    }

    public function store(StoreMembershipRequestRequest $request): JsonResponse
    {
        $user = $request->user();
        $payload = $this->service->create($user, $request->validated());

        return ApiResponse::success([
            'membership_request' => $this->transformRequest($payload, app()->getLocale()),
        ], [], 201);
    }

    public function update(UpdateMembershipRequestRequest $request, MembershipRequest $membershipRequest): JsonResponse
    {
        $this->abortIfUnauthorized($membershipRequest);

        $updated = $this->service->update($membershipRequest, $request->validated());

        return ApiResponse::success([
            'membership_request' => $this->transformRequest($updated, app()->getLocale()),
        ]);
    }

    public function submit(MembershipRequest $membershipRequest): JsonResponse
    {
        $this->abortIfUnauthorized($membershipRequest);

        $submitted = $this->service->submit($membershipRequest);

        return ApiResponse::success([
            'membership_request' => $this->transformRequest($submitted, app()->getLocale()),
        ]);
    }

    public function destroy(MembershipRequest $membershipRequest): JsonResponse
    {
        $this->abortIfUnauthorized($membershipRequest);

        $reason = request()->input('reason');
        $cancelled = $this->service->cancel($membershipRequest, $reason);

        return ApiResponse::success([
            'membership_request' => $this->transformRequest($cancelled, app()->getLocale()),
        ]);
    }

    private function transformRequest(MembershipRequest $membershipRequest, string $locale): array
    {
        $membershipRequest->loadMissing(['documents', 'membershipType']);

        $documents = $membershipRequest->documents
            ->map(fn ($document) => [
                'id' => $document->id,
                'document_type_id' => $document->document_type_id,
                'status' => $document->status,
                'original_name' => $document->original_name,
                'uploaded_at' => optional($document->created_at)->toIso8601String(),
                'review_notes' => $document->review_notes,
            ])
            ->values()
            ->all();

        $typePayload = $membershipRequest->membershipType
            ? $this->sanitizeTypePayload($this->catalog->transformType($membershipRequest->membershipType, $locale))
            : null;

        return [
            'id' => $membershipRequest->id,
            'status' => $membershipRequest->status,
            'payment_status' => $membershipRequest->payment_status,
            'membership_type' => $typePayload,
            'name' => $membershipRequest->name,
            'phone' => $membershipRequest->phone,
            'email' => $membershipRequest->email,
            'province_id' => $membershipRequest->province_id,
            'district_id' => $membershipRequest->district_id,
            'local_level_id' => $membershipRequest->local_level_id,
            'submitted_at' => optional($membershipRequest->submitted_at)->toIso8601String(),
            'awaiting_payment_at' => optional($membershipRequest->awaiting_payment_at)->toIso8601String(),
            'status_changed_at' => optional($membershipRequest->status_changed_at)->toIso8601String(),
            'needs_more_info_reason' => $membershipRequest->needs_more_info_reason,
            'documents' => $documents,
        ];
    }

    private function abortIfUnauthorized(MembershipRequest $membershipRequest): void
    {
        if ($membershipRequest->user_id !== request()->user()->id) {
            abort(403, 'You are not authorized to access this resource.');
        }
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function sanitizeTypePayload(array $payload): array
    {
        unset($payload['name_en'], $payload['name_ne'], $payload['description_en'], $payload['description_ne']);

        return $payload;
    }
}
