<?php

namespace App\Http\Controllers\Api\V1\Support;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Support\StoreTicketMessageRequest;
use App\Models\SupportTicket;
use App\Services\Support\SupportTicketService;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TicketMessageController extends Controller
{
    public function __construct(private readonly SupportTicketService $tickets) {}

    public function store(StoreTicketMessageRequest $request, SupportTicket $ticket): JsonResponse
    {
        if ($ticket->user_id !== $request->user()->id) {
            return ApiResponse::error('NOT_FOUND', __('Ticket not found.'), [], 404);
        }

        $message = $this->tickets->addUserMessage($ticket, $request->user(), $request->validated());

        return ApiResponse::success([
            'message' => [
                'id' => $message->id,
                'sender_type' => $message->sender_type,
                'body' => $message->body,
                'attachment_file_id' => $message->attachment_file_id,
                'sent_at' => optional($message->created_at)->toIso8601String(),
            ],
        ], status: 201);
    }
}
