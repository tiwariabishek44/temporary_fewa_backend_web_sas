<?php

namespace App\Http\Controllers\Api\V1\Chat;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Chat\StoreChatRequest;
use App\Models\Chat;
use App\Models\ChatParticipant;
use App\Services\Chat\BlockService;
use App\Services\Chat\ChatService;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ChatController extends Controller
{
    public function __construct(
        private readonly ChatService $chatService,
        private readonly BlockService $blockService,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $type = $request->query('type');
        $pageSize = max(5, min((int) $request->integer('page_size', 20), 50));

        $chats = $this->chatService->listChatsForUser($user, $type, $pageSize);

        $items = collect($chats->items())->map(fn (Chat $chat) => $this->transformChat($chat, $user->id))->values();

        return ApiResponse::paginated([
            'items' => $items,
        ], $chats, [
            'page_size' => $chats->perPage(),
            'filters' => array_filter(['type' => $type]),
        ]);
    }

    public function store(StoreChatRequest $request): JsonResponse
    {
        $user = $request->user();
        $data = $request->validated();

        $chat = $this->chatService->createDm(
            'user',
            $user->id,
            $data['recipient_type'],
            $data['recipient_id']
        );

        return ApiResponse::success([
            'chat' => $this->transformChat($chat, $user->id),
        ], status: 201);
    }

    public function show(Request $request, Chat $chat): JsonResponse
    {
        $user = $request->user();

        if (! $this->chatService->isParticipant($chat, 'user', $user->id)) {
            return ApiResponse::error('NOT_FOUND', __('chat.messages.not_participant'), [], 404);
        }

        // AC-UGC-3: hide inline messages from blocked users (either direction).
        $hiddenUserIds = $this->blockService->hiddenUserIds($user->id);

        $chat->load([
            'activeParticipants.user:id,name',
            'activeParticipants.user.member:id,user_id,profile_photo_file_id,profile_photo_path',
            'activeParticipants.user.member.profilePhotoFile:id,path',
            'activeParticipants.adminUser:id,name',
            'messages' => fn ($q) => $q->with(['senderUser:id,name', 'senderAdmin:id,name'])
                ->when($hiddenUserIds !== [], fn ($mq) => $mq->whereNotIn('sender_user_id', $hiddenUserIds))
                ->latest('created_at')->limit(50),
        ]);

        return ApiResponse::success([
            'chat' => $this->transformChatDetail($chat, $user->id),
        ]);
    }

    private function transformChat(Chat $chat, int $userId): array
    {
        // AC-UGC-3: users blocked either direction must not leak into the list.
        $hiddenUserIds = $this->blockService->hiddenUserIds($userId);

        $participant = $chat->activeParticipants
            ->first(fn (ChatParticipant $p) => $p->participant_type === 'user' && $p->user_id === $userId);

        $unreadCount = 0;
        if ($participant) {
            $unreadCount = $chat->messages()
                ->when($participant->last_read_at, fn ($q) => $q->where('created_at', '>', $participant->last_read_at))
                ->where(function ($q) use ($userId): void {
                    $q->where('sender_type', '!=', 'user')
                        ->orWhere('sender_user_id', '!=', $userId);
                })
                ->when($hiddenUserIds !== [], fn ($q) => $q->whereNotIn('sender_user_id', $hiddenUserIds))
                // AC-UGC-6: a removed message carries no content — don't count it.
                ->whereNull('removed_at')
                ->count();
        }

        $latest = $chat->latestMessage;

        // Don't expose a blocked author's message as the thread preview.
        if ($latest && $latest->sender_user_id !== null && in_array((int) $latest->sender_user_id, $hiddenUserIds, true)) {
            $latest = null;
        }

        // AC-UGC-6: redact an admin-removed latest message so the thread preview
        // shows the tombstone, never the removed content.
        $latest?->redactIfRemoved();

        return [
            'id' => $chat->id,
            'type' => $chat->type,
            'name' => $chat->name,
            'is_active' => $chat->is_active,
            'last_message_at' => optional($chat->last_message_at)->toIso8601String(),
            'unread_count' => $unreadCount,
            'participants' => $chat->activeParticipants->map(fn (ChatParticipant $p) => [
                'id' => $p->user_id ?? $p->admin_user_id,
                'type' => $p->participant_type,
                'name' => $p->participant_type === 'user'
                    ? $p->user?->name
                    : $p->adminUser?->name,
                'role' => $p->role,
                'avatar_url' => $this->resolveParticipantAvatarUrl($p),
            ])->values()->all(),
            'latest_message' => $latest ? [
                'id' => $latest->id,
                'sender_type' => $latest->sender_type,
                'sender_id' => $latest->sender_user_id ?? $latest->sender_admin_id,
                'sender_name' => $latest->sender_type === 'user'
                    ? $latest->senderUser?->name
                    : $latest->senderAdmin?->name,
                'body' => $latest->body,
                'sent_at' => optional($latest->created_at)->toIso8601String(),
            ] : null,
        ];
    }

    private function resolveParticipantAvatarUrl(ChatParticipant $p): ?string
    {
        if ($p->participant_type !== 'user') {
            return null;
        }

        $member = $p->user?->member;

        return $member?->profilePhotoFile ? $member->profilePhotoUrl() : null;
    }

    private function transformChatDetail(Chat $chat, int $userId): array
    {
        $base = $this->transformChat($chat, $userId);

        $base['messages'] = $chat->messages
            ->sortBy('created_at')
            // AC-UGC-6: redact admin-removed messages inline (tombstone body,
            // attachment nulled) before serializing the thread.
            ->map(fn ($m) => $m->redactIfRemoved())
            ->map(fn ($m) => [
                'id' => $m->id,
                'sender_type' => $m->sender_type,
                'sender_id' => $m->sender_user_id ?? $m->sender_admin_id,
                'sender_name' => $m->sender_type === 'user'
                    ? $m->senderUser?->name
                    : $m->senderAdmin?->name,
                'body' => $m->body,
                'attachment_file_id' => $m->attachment_file_id,
                'reply_to_message_id' => $m->reply_to_message_id,
                'sent_at' => optional($m->created_at)->toIso8601String(),
            ])->values()->all();

        return $base;
    }
}
