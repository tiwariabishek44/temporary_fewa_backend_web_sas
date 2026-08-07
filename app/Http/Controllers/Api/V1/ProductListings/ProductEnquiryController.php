<?php

namespace App\Http\Controllers\Api\V1\ProductListings;

use App\Models\ProductListing;
use App\Services\Chat\ChatService;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ProductEnquiryController
{
    public function store(Request $request, ProductListing $product, ChatService $chatService): JsonResponse
    {
        abort_unless($product->isActive(), 404);

        $buyer = $request->user('sanctum') ?? $request->user();
        abort_if($buyer === null, 401);

        $sellerUserId = $product->businessListing->user_id;
        abort_if($buyer->id === $sellerUserId, 422, 'You cannot enquire about your own product.');

        $chat = $chatService->createDm('user', $buyer->id, 'user', $sellerUserId);
        $message = $chatService->sendMessage($chat, 'user', $buyer->id, null, [
            'body' => __('I am interested in :name.', ['name' => $product->name]),
            'product_listing_id' => $product->id,
        ]);

        return ApiResponse::success(['chat_id' => $chat->id, 'message_id' => $message->id]);
    }
}
