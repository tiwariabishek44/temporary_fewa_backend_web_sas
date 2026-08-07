<?php

namespace App\Http\Controllers\Api\V1\Recall;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Recall\SubmitRecallReportRequest;
use App\Http\Resources\Api\V1\Recall\RecallReportResource;
use App\Models\RecallItem;
use App\Models\RecallNotice;
use App\Models\RecallReport;
use App\Support\Api\ApiResponse;
use App\Support\Visibility\AudienceScope;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class RecallReportController extends Controller
{
    public function store(SubmitRecallReportRequest $request): JsonResponse
    {
        $data = $request->validated();

        if (! empty($data['recall_notice_id'])) {
            $notice = RecallNotice::findOrFail($data['recall_notice_id']);
            $item = RecallItem::where('id', $data['recall_item_id'])
                ->where('recall_notice_id', $notice->id)
                ->firstOrFail();

            if (! AudienceScope::userCanSee($request->user(), 'recall')) {
                return ApiResponse::error('RECALL_AUDIENCE_RESTRICTED', 'You do not have access to this recall.', [], 403);
            }

            if ($notice->status === 'withdrawn') {
                return ApiResponse::error('RECALL_WITHDRAWN', 'This recall notice has been withdrawn.', [], 422);
            }

            if ($notice->status !== 'published') {
                return ApiResponse::error('RECALL_NOT_PUBLISHED', 'This recall notice is not available for reporting.', [], 422);
            }

            $data['product_name'] = $item->medicine_name;
            $data['batch_number'] = $item->batch_number;
        }

        $report = RecallReport::create(array_merge($data, [
            'user_id' => $request->user()->id,
            'submitted_at' => now(),
            'ip_address' => $request->ip(),
        ]));

        return ApiResponse::success((new RecallReportResource($report))->resolve())->setStatusCode(201);
    }

    public function index(Request $request): JsonResponse
    {
        $page = RecallReport::query()
            ->where('user_id', $request->user()->id)
            ->orderByDesc('submitted_at')
            ->cursorPaginate(20);

        return ApiResponse::paginated(
            ['items' => RecallReportResource::collection($page->items())],
            $page
        );
    }

    public function show(Request $request, RecallReport $recallReport): JsonResponse
    {
        if ($recallReport->user_id !== $request->user()->id) {
            return ApiResponse::error('FORBIDDEN', 'You do not have access to this report.', [], 403);
        }

        return ApiResponse::success((new RecallReportResource($recallReport))->resolve());
    }
}
