<?php

namespace App\Http\Controllers\Api\V1\Chat;

use App\Http\Controllers\Controller;
use App\Services\Chat\ChatService;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ChatUnreadController extends Controller
{
    public function __construct(private readonly ChatService $chatService) {}

    public function __invoke(Request $request): JsonResponse
    {
        $count = $this->chatService->getUnreadCountForUser($request->user());

        return ApiResponse::success(['count' => $count]);
    }
}
