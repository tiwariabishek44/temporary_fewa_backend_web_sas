<?php

namespace App\Http\Controllers\Api\V1\Notifications;

use App\Http\Controllers\Controller;
use App\Models\Notification;
use App\Models\NotificationRead;
use App\Services\Notifications\NotificationInboxService;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class NotificationController extends Controller
{
    public function __construct(private readonly NotificationInboxService $inbox) {}

    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $locale = $request->query('lang', app()->getLocale());
        $pageSize = max(5, min((int) $request->integer('page_size', 20), 50));
        $cursor = $request->query('cursor');

        $query = $this->inbox->queryForUser($user)
            ->with(['recipients' => fn ($relation) => $relation->where('user_id', $user->id)])
            ->orderByDesc('sent_at')
            ->orderByDesc('created_at')
            ->orderBy('id');

        $paginator = $query->cursorPaginate(
            perPage: $pageSize,
            columns: ['*'],
            cursorName: 'cursor',
            cursor: $cursor
        );

        $collection = $paginator->getCollection();

        $reads = NotificationRead::query()
            ->where('user_id', $user->id)
            ->whereIn('notification_id', $collection->pluck('id'))
            ->get()
            ->keyBy('notification_id');

        $items = $collection->map(function (Notification $notification) use ($locale, $user, $reads): array {
            $recipient = $notification->recipients->firstWhere('user_id', $user->id);
            $readRecord = $reads->get($notification->id);

            return [
                'id' => $notification->id,
                'type' => $notification->type,
                'title' => $notification->localizedTitle($locale),
                'body' => $notification->localizedBody($locale),
                'link' => $notification->link,
                'data' => $notification->data,
                'channel_mask' => $notification->channel_mask,
                'channels' => $this->inbox->channelsFromMask($notification->channel_mask),
                'deep_link' => $notification->link,
                'recipient_status' => $recipient?->status,
                'sent_at' => optional($notification->sent_at ?? $notification->created_at)->toIso8601String(),
                'read' => (bool) optional($readRecord)->read_at,
                'dismissed' => (bool) optional($readRecord)->dismissed_at,
            ];
        })->values();

        $unreadCount = $this->inbox->unreadCount($user);

        return ApiResponse::paginated([
            'items' => $items,
        ], $paginator, [
            'page_size' => $paginator->perPage(),
            'unread_count' => $unreadCount,
        ]);
    }

    public function show(Request $request, Notification $notification): JsonResponse
    {
        $user = $request->user();

        if (! $this->inbox->userCanAccess($user, $notification)) {
            return ApiResponse::error('NOT_FOUND', __('Notification not found.'), [], 404);
        }

        $locale = $request->query('lang', app()->getLocale());

        $notification->load(['recipients' => fn ($relation) => $relation->where('user_id', $user->id), 'notice']);

        return ApiResponse::success([
            'notification' => $this->transformNotification($notification, $user, $locale),
        ]);
    }

    public function destroy(Request $request, Notification $notification): JsonResponse
    {
        $user = $request->user();

        $this->inbox->dismiss($user, $notification);

        return ApiResponse::success([
            'dismissed' => true,
        ]);
    }

    private function transformNotification(Notification $notification, $user, string $locale): array
    {
        $recipient = $notification->recipients->firstWhere('user_id', $user->id);

        $readRecord = NotificationRead::query()
            ->where('notification_id', $notification->id)
            ->where('user_id', $user->id)
            ->first();

        return [
            'id' => $notification->id,
            'type' => $notification->type,
            'title' => $notification->localizedTitle($locale),
            'body' => $notification->localizedBody($locale),
            'link' => $notification->link,
            'data' => $notification->data,
            'channels' => $this->inbox->channelsFromMask($notification->channel_mask),
            'channel_mask' => $notification->channel_mask,
            'sent_at' => optional($notification->sent_at ?? $notification->created_at)->toIso8601String(),
            'recipient_status' => $recipient?->status,
            'read_at' => optional($readRecord?->read_at)->toIso8601String(),
            'dismissed_at' => optional($readRecord?->dismissed_at)->toIso8601String(),
        ];
    }
}
