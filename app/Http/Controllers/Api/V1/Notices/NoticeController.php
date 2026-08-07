<?php

namespace App\Http\Controllers\Api\V1\Notices;

use App\Http\Controllers\Controller;
use App\Models\Notice;
use App\Models\Notification;
use App\Services\Notifications\NotificationInboxService;
use App\Services\PublicSite\NoticeBoard;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class NoticeController extends Controller
{
    public function __construct(
        private readonly NoticeBoard $noticeBoard,
        private readonly NotificationInboxService $inbox
    ) {}

    public function index(Request $request): JsonResponse
    {
        $locale = $request->query('lang', app()->getLocale());
        $pageSize = (int) $request->integer('page_size', 20);
        $pageSize = max(5, min($pageSize, 50));
        $cursor = $request->query('cursor');
        $validOnly = $request->boolean('valid_only', true);
        $includeAllLocales = $request->boolean('include_all_locales', false);

        $listing = $this->noticeBoard->listNotices(
            locale: $locale,
            pageSize: $pageSize,
            cursor: $cursor,
            onlyValid: $validOnly,
            includeAllLocales: $includeAllLocales
        );

        return ApiResponse::paginated(
            ['items' => $listing['items']],
            $listing,
            ['page_size' => $listing['page_size']]
        );
    }

    public function show(Request $request, Notice $notice): JsonResponse
    {
        if ($notice->publish_status !== 'published' || ! $notice->published_at || $notice->published_at->gt(now())) {
            return ApiResponse::error('NOT_FOUND', __('notices.api.not_found'), status: 404);
        }

        $locale = $request->query('lang', app()->getLocale());
        $includeAllLocales = $request->boolean('include_all_locales', false);

        $detail = $this->noticeBoard->detail($notice, $locale, $includeAllLocales);

        return ApiResponse::success($detail);
    }

    public function latest(Request $request): JsonResponse
    {
        $locale = $request->query('lang', app()->getLocale());
        $limit = (int) $request->integer('limit', 4);
        $limit = max(1, min($limit, 12));
        $validOnly = $request->boolean('valid_only', true);
        $includeAllLocales = $request->boolean('include_all_locales', false);

        $items = $this->noticeBoard->listLatest(
            locale: $locale,
            limit: $limit,
            onlyValid: $validOnly,
            includeAllLocales: $includeAllLocales
        );

        return ApiResponse::success(
            ['items' => $items],
            [
                'limit' => $limit,
                'valid_only' => $validOnly,
            ]
        );
    }

    public function markRead(Request $request, Notice $notice): JsonResponse
    {
        if (! $request->user()) {
            return ApiResponse::error('PERMISSION_DENIED', __('notices.api.auth_required'), status: 401);
        }

        $notificationId = null;

        $notification = Notification::query()
            ->where('type', 'notice_published')
            ->where('link', "/notices/{$notice->id}")
            ->orderByDesc('sent_at')
            ->orderByDesc('id')
            ->first();

        if ($notification) {
            $notificationId = $notification->id;
            $this->inbox->markAsRead($request->user(), [$notification->id]);
        }

        return ApiResponse::success([
            'read' => true,
            'notification_id' => $notificationId,
        ]);
    }
}
