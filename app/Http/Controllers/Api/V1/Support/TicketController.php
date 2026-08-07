<?php

namespace App\Http\Controllers\Api\V1\Support;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Support\StoreTicketRequest;
use App\Models\SupportTicket;
use App\Services\Support\SupportTicketService;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TicketController extends Controller
{
    public function __construct(private readonly SupportTicketService $tickets) {}

    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $status = $request->query('status');
        $pageSize = max(5, min((int) $request->integer('page_size', 10), 50));

        $tickets = SupportTicket::query()
            ->where('user_id', $user->id)
            ->when($status, fn ($query) => $query->where('status', $status))
            ->with(['messages' => fn ($query) => $query->latest('created_at')->limit(1)])
            ->latest('updated_at')
            ->cursorPaginate($pageSize);

        $items = $tickets->map(fn (SupportTicket $ticket) => $this->transformTicket($ticket, includeMessages: false))->values();

        return ApiResponse::paginated([
            'items' => $items,
        ], $tickets, [
            'page_size' => $tickets->perPage(),
            'filters' => array_filter([
                'status' => $status,
            ]),
        ]);
    }

    public function store(StoreTicketRequest $request): JsonResponse
    {
        $ticket = $this->tickets->createTicket($request->user(), $request->validated());

        return ApiResponse::success([
            'ticket' => $this->transformTicket($ticket->load('messages')),
        ], status: 201);
    }

    public function show(Request $request, SupportTicket $ticket): JsonResponse
    {
        if ($ticket->user_id !== $request->user()->id) {
            return ApiResponse::error('NOT_FOUND', __('Ticket not found.'), [], 404);
        }

        $ticket->load(['messages' => fn ($query) => $query->orderBy('created_at')]);

        return ApiResponse::success([
            'ticket' => $this->transformTicket($ticket),
        ]);
    }

    private function transformTicket(SupportTicket $ticket, bool $includeMessages = true): array
    {
        $payload = [
            'id' => $ticket->id,
            'reference' => $ticket->reference,
            'subject' => $ticket->subject,
            'category' => $ticket->category,
            'status' => $ticket->status,
            'created_at' => optional($ticket->created_at)->toIso8601String(),
            'updated_at' => optional($ticket->updated_at)->toIso8601String(),
            'closed_at' => optional($ticket->closed_at)->toIso8601String(),
        ];

        if ($includeMessages) {
            $payload['messages'] = $ticket->messages
                ->map(fn ($message) => [
                    'id' => $message->id,
                    'sender_type' => $message->sender_type,
                    'body' => $message->body,
                    'attachment_file_id' => $message->attachment_file_id,
                    'sent_at' => optional($message->created_at)->toIso8601String(),
                ])->values()->all();
        } else {
            $latest = $ticket->messages->first();
            $payload['latest_message'] = $latest ? [
                'id' => $latest->id,
                'sender_type' => $latest->sender_type,
                'body' => $latest->body,
                'sent_at' => optional($latest->created_at)->toIso8601String(),
            ] : null;
        }

        return $payload;
    }
}
