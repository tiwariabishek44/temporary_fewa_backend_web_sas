<?php

namespace App\Http\Controllers\Api\V1\Chat;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Chat\StoreChatMessageRequest;
use App\Models\Chat;
use App\Services\Chat\ChatService;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ChatMessageController extends Controller
{
    public function __construct(private readonly ChatService $chatService) {}

    public function index(Request $request, Chat $chat): JsonResponse
    {
        $user = $request->user();

        if (! $this->chatService->isParticipant($chat, 'user', $user->id)) {
            return ApiResponse::error('NOT_FOUND', __('chat.messages.not_participant'), [], 404);
        }

        $since = $request->query('since');
        $pageSize = max(5, min((int) $request->integer('page_size', 50), 100));

        // AC-UGC-3: hide messages from users the viewer blocked / who blocked them.
        $messages = $this->chatService->getMessagesForViewer($chat, 'user', $user->id, $since, $pageSize);

        $items = collect($messages->items())->map(fn ($m) => [
            'id' => $m->id,
            'sender_type' => $m->sender_type,
            'sender_id' => $m->sender_user_id ?? $m->sender_admin_id,
            'sender_name' => $m->sender_type === 'user'
                ? $m->senderUser?->name
                : $m->senderAdmin?->name,
            'body' => $m->body,
            'attachment_file_id' => $m->attachment_file_id,
            'reply_to_message_id' => $m->reply_to_message_id,
            'product_listing_id' => $m->product_listing_id,
            'product' => ($m->product_listing_id && $m->productListing && $m->productListing->isActive()) ? [
                'id' => $m->productListing->id,
                'name' => $m->productListing->name,
                'price' => $m->productListing->price !== null ? (float) $m->productListing->price : null,
                'primary_image_url' => optional($m->productListing->primaryImage)->url,
            ] : null,
            'sent_at' => optional($m->created_at)->toIso8601String(),
        ])->values();

        $lastMessage = $items->last();
        $pollSince = $lastMessage ? $lastMessage['sent_at'] : $since;

        return ApiResponse::paginated([
            'items' => $items,
        ], $messages, [
            'page_size' => $messages->perPage(),
            'poll_since' => $pollSince,
        ]);
    }

    public function store(StoreChatMessageRequest $request, Chat $chat): JsonResponse
    {
        $user = $request->user();

        if (! $this->chatService->isParticipant($chat, 'user', $user->id)) {
            return ApiResponse::error('NOT_FOUND', __('chat.messages.not_participant'), [], 404);
        }

        $message = $this->chatService->sendMessage(
            $chat,
            'user',
            $user->id,
            null,
            $request->validated()
        );

        $message->loadMissing('productListing.primaryImage');

        return ApiResponse::success([
            'message' => [
                'id' => $message->id,
                'sender_type' => $message->sender_type,
                'sender_id' => $message->sender_user_id,
                'sender_name' => $user->name,
                'body' => $message->body,
                'attachment_file_id' => $message->attachment_file_id,
                'reply_to_message_id' => $message->reply_to_message_id,
                'product_listing_id' => $message->product_listing_id,
                'product' => ($message->product_listing_id && $message->productListing && $message->productListing->isActive()) ? [
                    'id' => $message->productListing->id,
                    'name' => $message->productListing->name,
                    'price' => $message->productListing->price !== null ? (float) $message->productListing->price : null,
                    'primary_image_url' => optional($message->productListing->primaryImage)->url,
                ] : null,
                'sent_at' => optional($message->created_at)->toIso8601String(),
            ],
        ], status: 201);
    }
}
