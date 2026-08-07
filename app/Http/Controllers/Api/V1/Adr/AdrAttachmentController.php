<?php

namespace App\Http\Controllers\Api\V1\Adr;

use App\Http\Controllers\Controller;
use App\Models\AdrReport;
use App\Models\AdrReportAttachment;
use App\Models\Member;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;

class AdrAttachmentController extends Controller
{
    public function __invoke(Request $request, string $trackingId, int $attachment): JsonResponse
    {
        $member = $this->resolveMember($request);
        if ($member === null) {
            return ApiResponse::error('NOT_A_MEMBER', 'Logged-in user is not a member.', [], 403);
        }

        $report = AdrReport::ownedBy($member->id)->where('tracking_id', $trackingId)->first();
        if ($report === null) {
            return ApiResponse::error('NOT_FOUND', 'Report not found.', [], 404);
        }

        $att = AdrReportAttachment::where('adr_report_id', $report->id)->find($attachment);
        if ($att === null) {
            return ApiResponse::error('NOT_FOUND', 'Attachment not found.', [], 404);
        }

        // Bind the owning member's user id into the signature so the anonymous
        // CachedNetworkImage case (mobile sends no bearer alongside the signed
        // URL) can still be authorized in PrivateFileDownloadController. The
        // report is already proven to belong to $member via ownedBy() above.
        $url = URL::temporarySignedRoute(
            'files.private',
            now()->addMinutes(60),
            ['path' => $att->path, 'uid' => $member->user_id],
        );

        return ApiResponse::success([
            'url' => $url,
            'expires_at' => now()->addMinutes(60)->toIso8601String(),
            'mime_type' => $att->mime_type,
            'original_name' => $att->original_name,
        ]);
    }

    private function resolveMember(Request $request): ?Member
    {
        $user = $request->user();

        return $user ? Member::where('user_id', $user->id)->first() : null;
    }
}
