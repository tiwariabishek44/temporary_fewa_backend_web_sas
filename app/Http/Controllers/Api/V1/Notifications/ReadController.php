<?php

namespace App\Http\Controllers\Api\V1\Notifications;

use App\Http\Controllers\Controller;
use App\Models\Notification;
use App\Services\Notifications\NotificationInboxService;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ReadController extends Controller
{
    public function __construct(private readonly NotificationInboxService $inbox) {}

    public function __invoke(Request $request, Notification $notification): JsonResponse
    {
        $user = $request->user();

        $exists = $this->inbox->queryForUser($user)
            ->where('id', $notification->id)
            ->exists();

        if (! $exists) {
            return ApiResponse::error('NOT_FOUND', __('Notification not found.'), [], 404);
        }

        $this->inbox->markAsRead($user, [$notification->id]);

        return ApiResponse::success([
            'read' => true,
        ]);
    }
}
