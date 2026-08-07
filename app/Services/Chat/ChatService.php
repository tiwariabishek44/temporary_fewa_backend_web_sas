<?php

namespace App\Services\Chat;

use App\Exceptions\Chat\ChatUserBlockedException;
use App\Models\AdminUser;
use App\Models\Chat;
use App\Models\ChatMessage;
use App\Models\ChatParticipant;
use App\Models\File;
use App\Models\User;
use Illuminate\Contracts\Pagination\CursorPaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ChatService
{
    public function __construct(
        private readonly ChatContentModerationService $moderation = new ChatContentModerationService,
        private readonly BlockService $blocks = new BlockService,
    ) {}

    /**
     * Create a DM between two participants, or return existing one.
     */
    public function createDm(string $initiatorType, int $initiatorId, string $recipientType, int $recipientId): Chat
    {
        if (! ChatSettingsHelper::isDmAllowed($initiatorType, $recipientType)) {
            throw ValidationException::withMessages([
                'type' => [__('chat.messages.chat_type_disabled')],
            ]);
        }

        // AC-UGC-3: a DM cannot be opened or continued between two users when a
        // block exists in EITHER direction. Admin DMs are never block-gated
        // (blocking is a user-to-user affordance only).
        if ($initiatorType === 'user' && $recipientType === 'user'
            && $this->blocks->isBlockedBetween($initiatorId, $recipientId)) {
            throw new ChatUserBlockedException;
        }

        $existing = $this->findExistingDm($initiatorType, $initiatorId, $recipientType, $recipientId);

        if ($existing) {
            return $existing->load('activeParticipants');
        }

        return DB::transaction(function () use ($initiatorType, $initiatorId, $recipientType, $recipientId): Chat {
            $chat = Chat::query()->create([
                'type' => Chat::TYPE_DM,
                'is_active' => true,
                'created_by_type' => $initiatorType,
                'created_by_user_id' => $initiatorType === 'user' ? $initiatorId : null,
                'created_by_admin_id' => $initiatorType === 'admin' ? $initiatorId : null,
            ]);

            $this->addParticipantRecord($chat, $initiatorType, $initiatorId, ChatParticipant::ROLE_MEMBER);
            $this->addParticipantRecord($chat, $recipientType, $recipientId, ChatParticipant::ROLE_MEMBER);

            return $chat->load('activeParticipants');
        });
    }

    /**
     * Create a group chat (admin only).
     */
    public function createGroup(AdminUser $admin, array $payload): Chat
    {
        if (! ChatSettingsHelper::isGroupEnabled()) {
            throw ValidationException::withMessages([
                'type' => [__('chat.messages.chat_type_disabled')],
            ]);
        }

        return DB::transaction(function () use ($admin, $payload): Chat {
            $chat = Chat::query()->create([
                'type' => Chat::TYPE_GROUP,
                'is_active' => true,
                'name' => $payload['name'],
                'description' => $payload['description'] ?? null,
                'created_by_type' => 'admin',
                'created_by_admin_id' => $admin->id,
            ]);

            $this->addParticipantRecord($chat, 'admin', $admin->id, ChatParticipant::ROLE_OWNER);

            foreach ($payload['participant_ids'] ?? [] as $participantId) {
                $type = $payload['participant_type'] ?? 'user';
                $this->addParticipantRecord($chat, $type, $participantId, ChatParticipant::ROLE_MEMBER);
            }

            return $chat->load('activeParticipants');
        });
    }

    /**
     * Send a message in a chat.
     */
    public function sendMessage(Chat $chat, string $senderType, ?int $senderUserId, ?int $senderAdminId, array $payload): ChatMessage
    {
        // AC-UGC-1: server-side objectionable-content gate. Runs BEFORE the
        // transaction so a blocked message never persists and the
        // ChatMessageObserver (push fan-out) never fires.
        $this->moderation->assertClean((string) ($payload['body'] ?? ''));

        // AC-UGC-3: in a DM, a sender who is blocked by (or has blocked) the
        // other participant cannot send. Same pre-transaction placement as the
        // moderation gate so no row persists and no push fan-out fires.
        $this->assertNotBlockedInDm($chat, $senderType, $senderUserId);

        $message = DB::transaction(function () use ($chat, $senderType, $senderUserId, $senderAdminId, $payload): ChatMessage {
            if (! empty($payload['attachment_file_id'])) {
                $this->validateAttachment((int) $payload['attachment_file_id'], $senderType, $senderUserId);
            }

            /** @var ChatMessage $message */
            $message = $chat->messages()->create([
                'sender_type' => $senderType,
                'sender_user_id' => $senderUserId,
                'sender_admin_id' => $senderAdminId,
                'body' => $payload['body'],
                'attachment_file_id' => $payload['attachment_file_id'] ?? null,
                'reply_to_message_id' => $payload['reply_to_message_id'] ?? null,
                'product_listing_id' => $payload['product_listing_id'] ?? null,
            ]);

            $chat->forceFill(['last_message_at' => $message->created_at])->save();

            return $message;
        });

        // Push fan-out is now handled by ChatMessageObserver → NotifyChatMessageJob
        // → ChatPushNotifier. Keep sendMessage() free of inline dispatch so the
        // service stays a pure persistence concern.
        return $message;
    }

    /**
     * Mark a chat as read for a participant.
     */
    public function markRead(Chat $chat, string $participantType, int $participantId): void
    {
        $chat->participants()
            ->active()
            ->where('participant_type', $participantType)
            ->where($participantType === 'user' ? 'user_id' : 'admin_user_id', $participantId)
            ->update(['last_read_at' => now()]);
    }

    /**
     * List chats for a user with cursor pagination.
     */
    public function listChatsForUser(User $user, ?string $type, int $pageSize): CursorPaginator
    {
        return $this->baseChatsQuery('user', $user->id, $type, $this->blocks->hiddenUserIds($user->id))
            ->cursorPaginate($pageSize);
    }

    /**
     * List chats for an admin with cursor pagination.
     */
    public function listChatsForAdmin(AdminUser $admin, ?string $type, int $pageSize): CursorPaginator
    {
        return $this->baseChatsQuery('admin', $admin->id, $type)
            ->cursorPaginate($pageSize);
    }

    /**
     * Get messages for a chat as seen by a specific viewer, EXCLUDING messages
     * authored by anyone the viewer has blocked or who has blocked the viewer
     * (AC-UGC-3, bidirectional). The exclusion is applied in the query so cursor
     * pagination stays correct (hidden rows never consume a page slot).
     */
    public function getMessagesForViewer(Chat $chat, string $viewerType, int $viewerId, ?string $since, int $pageSize): CursorPaginator
    {
        // Only users participate in blocking; an admin viewer sees everything.
        $hiddenIds = $viewerType === 'user' ? $this->blocks->hiddenUserIds($viewerId) : [];

        $paginator = $this->messagesQuery($chat, $since, $hiddenIds)->cursorPaginate($pageSize);

        // AC-UGC-6: redact admin-removed messages (tombstone body, attachment
        // nulled) before they leave the service, so a removed message's original
        // content never reaches a recipient. The row is kept (not dropped) so
        // thread continuity holds for the rest of the conversation.
        return $paginator->through(fn (ChatMessage $message) => $message->redactIfRemoved());
    }

    /**
     * Shared message query. $hiddenSenderIds, when non-empty, excludes any
     * message authored by a user in that id set (block hiding).
     *
     * @param  list<int>  $hiddenSenderIds
     */
    private function messagesQuery(Chat $chat, ?string $since, array $hiddenSenderIds): HasMany
    {
        $query = $chat->messages()
            ->with(['senderUser:id,name', 'senderAdmin:id,name', 'productListing.primaryImage'])
            ->orderBy('created_at', 'asc');

        if ($since) {
            $query->where('created_at', '>', Carbon::parse($since));
        }

        if ($hiddenSenderIds !== []) {
            // Hide user-authored messages from blocked parties. Admin-authored
            // messages (sender_user_id null) are never hidden by a user block.
            $query->whereNotIn('sender_user_id', $hiddenSenderIds);
        }

        return $query;
    }

    /**
     * Get unread message count across all chats for a user.
     */
    public function getUnreadCountForUser(User $user): int
    {
        // AC-UGC-3: don't count messages from blocked users (either direction),
        // so the badge matches the (block-filtered) chat + message lists.
        return $this->baseUnreadCount('user', $user->id, $this->blocks->hiddenUserIds($user->id));
    }

    /**
     * Get unread message count across all chats for an admin.
     */
    public function getUnreadCountForAdmin(AdminUser $admin): int
    {
        return $this->baseUnreadCount('admin', $admin->id);
    }

    /**
     * Add a participant to a group chat.
     */
    public function addParticipant(Chat $chat, string $type, int $id, string $role = ChatParticipant::ROLE_MEMBER): ChatParticipant
    {
        return $this->addParticipantRecord($chat, $type, $id, $role);
    }

    /**
     * Remove a participant from a chat (soft leave).
     */
    public function removeParticipant(ChatParticipant $participant): void
    {
        $participant->update(['left_at' => now()]);
    }

    /**
     * Check if a user is an active participant in a chat.
     */
    public function isParticipant(Chat $chat, string $type, int $id): bool
    {
        return $chat->participants()
            ->active()
            ->where('participant_type', $type)
            ->where($type === 'user' ? 'user_id' : 'admin_user_id', $id)
            ->exists();
    }

    /**
     * AC-UGC-3: refuse a DM send when the user sender is blocked by, or has
     * blocked, the other DM participant. No-op for group chats, admin senders,
     * or DMs whose counterpart is an admin (blocking is user-to-user only).
     *
     * @throws ChatUserBlockedException
     */
    private function assertNotBlockedInDm(Chat $chat, string $senderType, ?int $senderUserId): void
    {
        if ($chat->type !== Chat::TYPE_DM || $senderType !== 'user' || $senderUserId === null) {
            return;
        }

        $otherUserId = $chat->participants()
            ->where('participant_type', 'user')
            ->where('user_id', '!=', $senderUserId)
            ->value('user_id');

        if ($otherUserId !== null && $this->blocks->isBlockedBetween($senderUserId, (int) $otherUserId)) {
            throw new ChatUserBlockedException;
        }
    }

    /**
     * Find an existing active DM between two participants.
     */
    public function findExistingDm(string $typeA, int $idA, string $typeB, int $idB): ?Chat
    {
        $columnA = $typeA === 'user' ? 'user_id' : 'admin_user_id';
        $columnB = $typeB === 'user' ? 'user_id' : 'admin_user_id';

        return Chat::query()
            ->where('type', Chat::TYPE_DM)
            ->where('is_active', true)
            ->whereHas('participants', function (Builder $q) use ($typeA, $columnA, $idA): void {
                $q->active()->where('participant_type', $typeA)->where($columnA, $idA);
            })
            ->whereHas('participants', function (Builder $q) use ($typeB, $columnB, $idB): void {
                $q->active()->where('participant_type', $typeB)->where($columnB, $idB);
            })
            ->first();
    }

    /**
     * @param  list<int>  $hiddenUserIds  user ids whose DM threads with the
     *                                    viewer must be hidden (AC-UGC-3).
     */
    private function baseChatsQuery(string $participantType, int $participantId, ?string $type, array $hiddenUserIds = []): Builder
    {
        $column = $participantType === 'user' ? 'user_id' : 'admin_user_id';

        return Chat::query()
            ->where('is_active', true)
            ->whereHas('participants', function (Builder $q) use ($participantType, $column, $participantId): void {
                $q->active()->where('participant_type', $participantType)->where($column, $participantId);
            })
            // Hide DM threads whose OTHER participant is blocked either way. The
            // guard only removes DMs (group chats remain listed): a DM is hidden
            // when it has an active user participant in the hidden id set.
            ->when($hiddenUserIds !== [], function (Builder $q) use ($hiddenUserIds): void {
                $q->whereDoesntHave('participants', function (Builder $pq) use ($hiddenUserIds): void {
                    $pq->active()
                        ->where('participant_type', 'user')
                        ->whereIn('user_id', $hiddenUserIds)
                        ->whereHas('chat', fn (Builder $cq) => $cq->where('type', Chat::TYPE_DM));
                });
            })
            ->when($type, fn (Builder $q) => $q->where('type', $type))
            ->with([
                'latestMessage',
                'activeParticipants.user:id,name',
                'activeParticipants.user.member:id,user_id,profile_photo_file_id,profile_photo_path',
                'activeParticipants.user.member.profilePhotoFile:id,path',
                'activeParticipants.adminUser:id,name',
            ])
            ->latest('last_message_at');
    }

    /**
     * @param  list<int>  $hiddenSenderIds  user ids whose messages must not be
     *                                      counted as unread (AC-UGC-3).
     */
    private function baseUnreadCount(string $participantType, int $participantId, array $hiddenSenderIds = []): int
    {
        $column = $participantType === 'user' ? 'user_id' : 'admin_user_id';
        $senderColumn = $participantType === 'user' ? 'sender_user_id' : 'sender_admin_id';

        $excludeOwn = function (Builder $mq) use ($participantType, $senderColumn, $participantId, $hiddenSenderIds): void {
            $mq->where(function (Builder $w) use ($participantType, $senderColumn, $participantId): void {
                $w->where('sender_type', '!=', $participantType)
                    ->orWhere($senderColumn, '!=', $participantId);
            });

            if ($hiddenSenderIds !== []) {
                $mq->whereNotIn('sender_user_id', $hiddenSenderIds);
            }

            // AC-UGC-6: an admin-removed message must not contribute to the
            // unread badge — it carries no content for the recipient to read.
            $mq->whereNull('removed_at');
        };

        return ChatParticipant::query()
            ->active()
            ->where('participant_type', $participantType)
            ->where($column, $participantId)
            ->whereHas('chat', function (Builder $q): void {
                $q->where('is_active', true);
            })
            ->where(function (Builder $q) use ($excludeOwn): void {
                $q->where(function (Builder $unread) use ($excludeOwn): void {
                    $unread->whereNull('last_read_at')
                        ->whereHas('chat.messages', $excludeOwn);
                })->orWhereHas('chat.messages', function (Builder $mq) use ($excludeOwn): void {
                    $mq->whereColumn('chat_messages.created_at', '>', 'chat_participants.last_read_at');
                    $excludeOwn($mq);
                });
            })
            ->count();
    }

    private function addParticipantRecord(Chat $chat, string $type, int $id, string $role): ChatParticipant
    {
        /** @var ChatParticipant $participant */
        $participant = $chat->participants()->create([
            'participant_type' => $type,
            'user_id' => $type === 'user' ? $id : null,
            'admin_user_id' => $type === 'admin' ? $id : null,
            'role' => $role,
            'joined_at' => now(),
        ]);

        return $participant;
    }

    /**
     * Defense-in-depth attachment guard. The PRIMARY gate is the scoped `exists`
     * rule in StoreChatMessageRequest (a clean 422 before any side effect); this
     * backstop re-checks at the persistence layer so a foreign or wrong-collection
     * file id can never be stamped onto a message, whatever the caller.
     *
     * An attachment must be a PRIVATE file of the `chat_attachment` collection
     * (the collection POST /api/v1/files stamps for chat uploads) and — for a
     * user sender — one the sender THEMSELVES uploaded (files.owner_user_id).
     * This closes the file-id ownership-gap IDOR: before, only `scope === private`
     * was checked, so any participant could reference any other user's private
     * file (chat upload, payment slip, member document, …).
     *
     * The owner check is skipped for non-user senders (admin), which never carry
     * an attachment today; if that ever changes it still requires the correct
     * private chat-attachment collection.
     */
    private function validateAttachment(int $fileId, string $senderType, ?int $senderUserId): void
    {
        /** @var File|null $file */
        $file = File::query()->find($fileId);

        $valid = $file !== null
            && $file->scope === 'private'
            && $file->collection === 'chat_attachment'
            && ($senderType !== 'user' || (int) $file->owner_user_id === $senderUserId);

        if (! $valid) {
            throw ValidationException::withMessages([
                'attachment_file_id' => [__('Selected attachment is invalid.')],
            ]);
        }
    }
}
