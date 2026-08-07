<?php

namespace App\Services\Chat;

use App\Models\UserBlock;

/**
 * User-to-user blocking (AC-UGC-3 — Apple Guideline 1.2 UGC requirement).
 *
 * Owns the directional `user_blocks` rows and the read helpers the chat layer
 * uses to enforce blocks bidirectionally:
 *
 *   - {@see blockedUserIds()}   — ids the viewer has blocked.
 *   - {@see blockedByUserIds()} — ids who have blocked the viewer.
 *   - {@see isBlockedBetween()} — true when a block exists in EITHER direction.
 *
 * Message-list filtering hides authors in blockedUserIds ∪ blockedByUserIds;
 * DM send/open is refused when isBlockedBetween() holds for the two parties.
 */
class BlockService
{
    /**
     * Block $blockedId for $blockerId. Idempotent — a repeat call is a no-op.
     */
    public function block(int $blockerId, int $blockedId): UserBlock
    {
        return UserBlock::query()->firstOrCreate([
            'blocker_user_id' => $blockerId,
            'blocked_user_id' => $blockedId,
        ]);
    }

    /**
     * Remove the block $blockerId placed on $blockedId. No-op if absent.
     */
    public function unblock(int $blockerId, int $blockedId): void
    {
        UserBlock::query()
            ->where('blocker_user_id', $blockerId)
            ->where('blocked_user_id', $blockedId)
            ->delete();
    }

    /**
     * Ids the viewer has blocked.
     *
     * @return list<int>
     */
    public function blockedUserIds(int $viewerId): array
    {
        return UserBlock::query()
            ->where('blocker_user_id', $viewerId)
            ->pluck('blocked_user_id')
            ->map(fn ($id): int => (int) $id)
            ->all();
    }

    /**
     * Ids who have blocked the viewer.
     *
     * @return list<int>
     */
    public function blockedByUserIds(int $viewerId): array
    {
        return UserBlock::query()
            ->where('blocked_user_id', $viewerId)
            ->pluck('blocker_user_id')
            ->map(fn ($id): int => (int) $id)
            ->all();
    }

    /**
     * Union of {@see blockedUserIds()} and {@see blockedByUserIds()} — every
     * user whose messages must be hidden from the viewer (and vice versa).
     *
     * @return list<int>
     */
    public function hiddenUserIds(int $viewerId): array
    {
        return array_values(array_unique(array_merge(
            $this->blockedUserIds($viewerId),
            $this->blockedByUserIds($viewerId),
        )));
    }

    /**
     * Whether a block exists between the two users in EITHER direction.
     */
    public function isBlockedBetween(int $a, int $b): bool
    {
        return UserBlock::query()
            ->where(function ($q) use ($a, $b): void {
                $q->where('blocker_user_id', $a)->where('blocked_user_id', $b);
            })
            ->orWhere(function ($q) use ($a, $b): void {
                $q->where('blocker_user_id', $b)->where('blocked_user_id', $a);
            })
            ->exists();
    }
}
