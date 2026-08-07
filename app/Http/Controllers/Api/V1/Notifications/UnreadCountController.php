<?php

namespace App\Http\Controllers\Api\V1\Notifications;

use App\Http\Controllers\Controller;
use App\Services\Notifications\NotificationInboxService;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class UnreadCountController extends Controller
{
    public function __construct(private readonly NotificationInboxService $inbox) {}

    public function __invoke(Request $request): JsonResponse
    {
        $user = $request->user();

        return ApiResponse::success([
            'unread_count' => $this->inbox->unreadCount($user),
        ]);
    }
}
