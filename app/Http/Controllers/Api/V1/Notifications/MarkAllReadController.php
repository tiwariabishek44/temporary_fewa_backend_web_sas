<?php

namespace App\Http\Controllers\Api\V1\Notifications;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Notifications\MarkNotificationsReadRequest;
use App\Services\Notifications\NotificationInboxService;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;

class MarkAllReadController extends Controller
{
    public function __construct(private readonly NotificationInboxService $inbox) {}

    public function __invoke(MarkNotificationsReadRequest $request): JsonResponse
    {
        $user = $request->user();
        $validated = $request->validated();

        $ids = array_map(
            static fn ($value) => (int) $value,
            $validated['notification_ids'] ?? []
        );

        $updated = $this->inbox->markAsRead($user, $ids);

        return ApiResponse::success([
            'updated' => $updated,
            'unread_count' => $this->inbox->unreadCount($user),
        ]);
    }
}
