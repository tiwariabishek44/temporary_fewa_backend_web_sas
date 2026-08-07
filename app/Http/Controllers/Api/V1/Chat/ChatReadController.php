<?php

namespace App\Http\Controllers\Api\V1\Chat;

use App\Http\Controllers\Controller;
use App\Models\Chat;
use App\Services\Chat\ChatService;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ChatReadController extends Controller
{
    public function __construct(private readonly ChatService $chatService) {}

    public function update(Request $request, Chat $chat): JsonResponse
    {
        $user = $request->user();

        if (! $this->chatService->isParticipant($chat, 'user', $user->id)) {
            return ApiResponse::error('NOT_FOUND', __('chat.messages.not_participant'), [], 404);
        }

        $this->chatService->markRead($chat, 'user', $user->id);

        return ApiResponse::success(['marked' => true]);
    }
}
