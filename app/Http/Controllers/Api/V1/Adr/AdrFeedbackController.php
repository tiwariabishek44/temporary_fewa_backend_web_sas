<?php

namespace App\Http\Controllers\Api\V1\Adr;

use App\Http\Controllers\Controller;
use App\Models\AdrReport;
use App\Models\AdrReportFeedback;
use App\Models\Member;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AdrFeedbackController extends Controller
{
    public function markRead(Request $request, string $trackingId): JsonResponse
    {
        $member = $this->resolveMember($request);
        if ($member === null) {
            return ApiResponse::error('NOT_A_MEMBER', 'Logged-in user is not a member.', [], 403);
        }

        $report = AdrReport::ownedBy($member->id)->where('tracking_id', $trackingId)->first();
        if ($report === null) {
            return ApiResponse::error('NOT_FOUND', 'Report not found.', [], 404);
        }

        AdrReportFeedback::where('adr_report_id', $report->id)
            ->whereNull('read_at')
            ->update(['read_at' => now()]);

        return ApiResponse::success(['unread_count' => 0]);
    }

    private function resolveMember(Request $request): ?Member
    {
        $user = $request->user();
        return $user ? Member::where('user_id', $user->id)->first() : null;
    }
}
