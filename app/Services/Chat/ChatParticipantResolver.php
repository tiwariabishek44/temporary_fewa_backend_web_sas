<?php

namespace App\Services\Chat;

use App\Models\AdminUser;
use App\Models\Chat;
use App\Models\User;

class ChatParticipantResolver
{
    /**
     * Whether the given actor can read / post in the chat.
     * True if an active ChatParticipant row exists OR the chat has
     * `is_all_members = true` and the actor is an active user.
     */
    public function canAccess(Chat $chat, User|AdminUser $actor): bool
    {
        if (! $chat->is_active) {
            return false;
        }

        $type = $actor instanceof AdminUser ? 'admin' : 'user';

        if ($chat->is_all_members && $type === 'user' && $actor->is_active) {
            return true;
        }

        $column = $type === 'user' ? 'user_id' : 'admin_user_id';

        return $chat->participants()
            ->whereNull('left_at')
            ->where('participant_type', $type)
            ->where($column, $actor->id)
            ->exists();
    }

    /**
     * Resolve effective recipient user IDs for a chat — used for push notifications.
     * Excludes the sender.
     *
     * Returns an array of ['users' => [int], 'admins' => [int]].
     *
     * @return array{users: array<int>, admins: array<int>}
     */
    public function recipientIds(Chat $chat, string $senderType, int $senderId): array
    {
        $userIds = [];
        $adminIds = [];

        foreach ($chat->activeParticipants as $participant) {
            if ($participant->participant_type === 'user' && $participant->user_id) {
                if ($senderType === 'user' && $participant->user_id === $senderId) {
                    continue;
                }
                $userIds[] = $participant->user_id;
            } elseif ($participant->participant_type === 'admin' && $participant->admin_user_id) {
                if ($senderType === 'admin' && $participant->admin_user_id === $senderId) {
                    continue;
                }
                $adminIds[] = $participant->admin_user_id;
            }
        }

        if ($chat->is_all_members) {
            $extra = User::query()
                ->where('is_active', true)
                ->when($senderType === 'user', fn ($q) => $q->where('id', '!=', $senderId))
                ->pluck('id')
                ->all();

            $userIds = array_values(array_unique(array_merge($userIds, $extra)));
        }

        return [
            'users' => array_values(array_unique($userIds)),
            'admins' => array_values(array_unique($adminIds)),
        ];
    }
}
