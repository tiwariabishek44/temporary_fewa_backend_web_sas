<?php

namespace App\Services\Chat;

use App\Models\Chat;
use App\Models\ChatMessage;
use App\Models\ChatMessageReport;
use App\Models\User;
use Illuminate\Validation\ValidationException;

/**
 * User content reporting (AC-UGC-2 — Apple Guideline 1.2 UGC requirement).
 *
 * Persists user-submitted reports into the shared `chat_message_reports`
 * moderation queue, which an admin triages via
 * {@see \App\Livewire\Admin\Chat\ChatReportQueue}. A report targets EITHER a
 * single message ({@see reportMessage()}) OR a user ({@see reportUser()}).
 *
 * Both creators are idempotent so a double-tap / re-report is a harmless no-op:
 *   - message report — unique per (reporter, chat_message_id);
 *   - user report    — unique per (reporter, reported_user) while still pending.
 *
 * The ACTIONS taken on a report (delete the message, ban the user) are a
 * SEPARATE clause — this service only creates pending rows; the status
 * lifecycle columns (status / reviewed_by_admin_id / reviewed_at / admin_note)
 * are left ready for that follow-up.
 */
class ChatReportService
{
    public function __construct(private readonly ChatService $chats = new ChatService) {}

    /**
     * Report a single message in a chat the reporter participates in
     * (AC-UGC-2). Idempotent per (reporter, message): a repeat report returns
     * the existing row unchanged (the original reason is preserved).
     *
     * @throws ValidationException when the reporter is not a participant of the chat.
     */
    public function reportMessage(User $reporter, Chat $chat, ChatMessage $message, string $reason): ChatMessageReport
    {
        if (! $this->chats->isParticipant($chat, 'user', $reporter->id)) {
            throw ValidationException::withMessages([
                'chat' => [__('chat.messages.not_participant')],
            ]);
        }

        return ChatMessageReport::query()->firstOrCreate(
            [
                'reporter_user_id' => $reporter->id,
                'chat_message_id' => $message->id,
            ],
            [
                'chat_id' => $chat->id,
                'reason' => $reason,
                'status' => ChatMessageReport::STATUS_PENDING,
            ],
        );
    }

    /**
     * Report a user (AC-UGC-2) — the person rather than one message. Optionally
     * scoped to the chat the report originated from. Idempotent per (reporter,
     * reported_user) while a prior report is still pending: a repeat returns the
     * existing pending row (the original reason is preserved). A self-report is
     * rejected.
     *
     * @throws ValidationException on a self-report.
     */
    public function reportUser(User $reporter, User $reported, string $reason, ?Chat $chat = null): ChatMessageReport
    {
        if ($reporter->id === $reported->id) {
            throw ValidationException::withMessages([
                'user_id' => [__('chat.messages.cannot_report_self')],
            ]);
        }

        $existing = ChatMessageReport::query()
            ->where('reporter_user_id', $reporter->id)
            ->where('reported_user_id', $reported->id)
            ->where('status', ChatMessageReport::STATUS_PENDING)
            ->first();

        if ($existing) {
            return $existing;
        }

        return ChatMessageReport::query()->create([
            'reporter_user_id' => $reporter->id,
            'reported_user_id' => $reported->id,
            'chat_message_id' => null,
            'chat_id' => $chat?->id,
            'reason' => $reason,
            'status' => ChatMessageReport::STATUS_PENDING,
        ]);
    }
}
