<?php

namespace App\Services\Chat;

use App\Models\AdminUser;
use App\Models\ChatMessage;
use App\Models\User;

/**
 * Admin moderation actions for the chat (UGC) surface (AC-UGC-6 — Apple
 * Guideline 1.2 moderation-SLA tooling). Two affordances wired so a report can
 * be actioned within an SLA:
 *
 *   1. removeMessage() — soft, auditable removal of an objectionable message.
 *      The row is kept (thread continuity) but redacted in the API and excluded
 *      from unread counts. See ChatService::messagesQuery() / getUnreadCount*().
 *
 *   2. banUser() / unbanUser() — chat-scoped ejection of an abusive user. A
 *      banned user is blocked from every chat-USE route by EnsureNotChatBanned
 *      (alias `chat.not-banned`) so they cannot send / read chat — and thus can
 *      never trigger an outgoing push — while still being able to use the rest
 *      of the app (this is NOT a full login disable).
 *
 * Callers: the admin moderation queue (ChatReportQueue) and the admin chat
 * viewer (ChatDetail), both already permission-gated on `chats.manage`.
 */
class ChatModerationService
{
    /**
     * Remove a message as a moderator (AC-UGC-6). Idempotent: re-removing keeps
     * the FIRST removal stamp (admin + time) so the audit trail is not rewritten.
     */
    public function removeMessage(ChatMessage $message, AdminUser $admin): ChatMessage
    {
        if ($message->isRemoved()) {
            return $message;
        }

        $message->forceFill([
            'removed_at' => now(),
            'removed_by_admin_id' => $admin->id,
        ])->save();

        return $message;
    }

    /**
     * Ban a user from the chat (UGC) surface (AC-UGC-6). Idempotent: re-banning
     * keeps the original ban stamp. Records the moderating admin + optional
     * reason for the audit trail.
     */
    public function banUser(User $user, AdminUser $admin, ?string $reason = null): User
    {
        if ($user->isChatBanned()) {
            return $user;
        }

        $user->forceFill([
            'chat_banned_at' => now(),
            'chat_banned_by_admin_id' => $admin->id,
            'chat_ban_reason' => $reason,
        ])->save();

        return $user;
    }

    /**
     * Lift a user's chat ban (AC-UGC-6), restoring their access to the chat
     * surface. Clears the ban stamp + reason.
     */
    public function unbanUser(User $user): User
    {
        $user->forceFill([
            'chat_banned_at' => null,
            'chat_banned_by_admin_id' => null,
            'chat_ban_reason' => null,
        ])->save();

        return $user;
    }
}
