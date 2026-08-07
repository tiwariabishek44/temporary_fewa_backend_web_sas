<?php

namespace App\Http\Controllers\Api\V1\Chat;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Chat\StoreMessageReportRequest;
use App\Http\Requests\Api\V1\Chat\StoreUserReportRequest;
use App\Models\Chat;
use App\Models\ChatMessage;
use App\Models\User;
use App\Services\Chat\ChatReportService;
use App\Services\Chat\ChatService;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Content reporting endpoints (AC-UGC-2 — Apple Guideline 1.2). A user can
 * report a single MESSAGE or report a USER; both create a pending row in the
 * shared moderation queue the admin reviews.
 *
 * Reachable under `module:chats` but deliberately NOT behind the `chat.eula`
 * gate — reporting objectionable content is a safety affordance a user must be
 * able to use regardless of whether they have accepted the chat EULA (mirrors
 * the block endpoints).
 *
 * The ACTIONS on a report (delete message / ban user) are a SEPARATE clause.
 */
class ChatReportController extends Controller
{
    public function __construct(
        private readonly ChatReportService $reports,
        private readonly ChatService $chats,
    ) {}

    /**
     * Report a message. The caller must be a participant of {chat}, and
     * {message} must belong to {chat}. Idempotent per (reporter, message).
     */
    public function storeMessage(StoreMessageReportRequest $request, Chat $chat, ChatMessage $message): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        // 404 for a non-participant or a message that isn't in this chat —
        // mirrors ChatMessageController so existence isn't leaked.
        if (! $this->chats->isParticipant($chat, 'user', $user->id) || $message->chat_id !== $chat->id) {
            return ApiResponse::error('NOT_FOUND', __('chat.messages.not_participant'), [], 404);
        }

        $report = $this->reports->reportMessage($user, $chat, $message, $this->reason($request));

        return ApiResponse::success([
            'report' => $this->transform($report),
        ], status: 201);
    }

    /**
     * Report a user. 422 on a self-report (enforced in the request + service).
     * Idempotent per (reporter, reported_user) while a prior report is pending.
     */
    public function storeUser(StoreUserReportRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $validated = $request->validated();
        /** @var User $reported */
        $reported = User::query()->findOrFail((int) $validated['user_id']);
        $chat = isset($validated['chat_id']) ? Chat::query()->find((int) $validated['chat_id']) : null;

        $report = $this->reports->reportUser($user, $reported, $this->reason($request), $chat);

        return ApiResponse::success([
            'report' => $this->transform($report),
        ], status: 201);
    }

    /**
     * Compose the stored reason, prefixing the optional structured category so
     * the moderator sees the bucket without a separate column.
     */
    private function reason(Request $request): string
    {
        $reason = (string) $request->validated()['reason'];
        $category = $request->validated()['category'] ?? null;

        return $category ? "[{$category}] {$reason}" : $reason;
    }

    /**
     * @return array<string, mixed>
     */
    private function transform(\App\Models\ChatMessageReport $report): array
    {
        return [
            'id' => $report->id,
            'chat_id' => $report->chat_id,
            'chat_message_id' => $report->chat_message_id,
            'reported_user_id' => $report->reported_user_id,
            'reason' => $report->reason,
            'status' => $report->status,
            'created_at' => optional($report->created_at)->toIso8601String(),
        ];
    }
}
