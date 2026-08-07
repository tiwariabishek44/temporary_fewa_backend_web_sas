<?php

namespace App\Http\Controllers\Api\V1\Adr;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Adr\SubmitAdrReportRequest;
use App\Http\Resources\Api\V1\Adr\AdrReportResource;
use App\Models\Member;
use App\Services\Adr\AdrReportService;
use App\Services\Adr\PharmacyEligibilityService;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AdrReportController extends Controller
{
    public function index(\Illuminate\Http\Request $request): \Illuminate\Http\JsonResponse
    {
        $member = $this->resolveMember($request);
        if ($member === null) {
            return \App\Support\Api\ApiResponse::error('NOT_A_MEMBER', 'Logged-in user is not a member.', [], 403);
        }

        $perPage = (int) min(50, max(1, (int) $request->query('per_page', 20)));
        $statusFilter = $request->query('status');

        $query = \App\Models\AdrReport::query()
            ->ownedBy($member->id)
            ->orderByDesc('submitted_at')
            ->orderByDesc('id');

        if (in_array($statusFilter, ['submitted', 'under_review', 'reviewed'], true)) {
            $query->where('status', $statusFilter);
        }

        $page = $query->cursorPaginate($perPage);

        $items = $page->items();
        foreach ($items as $report) {
            $report->unread_feedback_count = $report->feedback()->whereNull('read_at')->count();
        }

        return \App\Support\Api\ApiResponse::paginated(
            \App\Http\Resources\Api\V1\Adr\AdrReportSummaryResource::collection($items)->resolve(),
            $page,
            meta: [
                'per_page' => $perPage,
            ],
        );
    }

    public function store(
        SubmitAdrReportRequest $request,
        PharmacyEligibilityService $eligibility,
        AdrReportService $reports,
    ): JsonResponse {
        $member = $this->resolveMember($request);
        if ($member === null) {
            return ApiResponse::error('NOT_A_MEMBER', 'Logged-in user is not a member.', [], 403);
        }

        $check = $eligibility->check($member);
        if (! $check['eligible']) {
            return ApiResponse::error($check['reason_code'], $check['reason'], [], 403);
        }

        $data = $request->safe()->except('attachments');

        $report = $reports->submit(
            $member,
            $data,
            $request->file('attachments') ?? [],
        );

        $report->loadMissing(['attachments', 'feedback']);

        return ApiResponse::success([
            'tracking_id' => $report->tracking_id,
            'status' => $report->status,
            'submitted_at' => $report->submitted_at->toIso8601String(),
            'report' => (new AdrReportResource($report))->toArray($request),
        ], status: 201);
    }

    public function show(\Illuminate\Http\Request $request, string $trackingId): \Illuminate\Http\JsonResponse
    {
        $member = $this->resolveMember($request);
        if ($member === null) {
            return \App\Support\Api\ApiResponse::error('NOT_A_MEMBER', 'Logged-in user is not a member.', [], 403);
        }

        $report = \App\Models\AdrReport::with(['attachments', 'feedback.adminUser'])
            ->ownedBy($member->id)
            ->where('tracking_id', $trackingId)
            ->first();

        if ($report === null) {
            return \App\Support\Api\ApiResponse::error('NOT_FOUND', 'Report not found.', [], 404);
        }

        return \App\Support\Api\ApiResponse::success(
            (new \App\Http\Resources\Api\V1\Adr\AdrReportResource($report))->toArray($request),
        );
    }

    private function resolveMember(Request $request): ?Member
    {
        $user = $request->user();

        return $user ? Member::where('user_id', $user->id)->first() : null;
    }
}
