<?php

namespace App\Services\Chat;

use App\Models\Chat;
use App\Models\ChatMessage;
use App\Models\DeviceToken;
use App\Models\User;
use App\Services\Notifications\PushNotifier;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

class ChatPushNotifier
{
    private const TOKEN_BATCH_SIZE = 100;

    public function __construct(
        private readonly PushNotifier $push,
        private readonly ChatParticipantResolver $resolver,
        private readonly BlockService $blocks = new BlockService,
    ) {}

    public function dispatch(Chat $chat, ChatMessage $message): void
    {
        // Mirror the tenant-secret guard in PushNotifier::send() so tenants
        // without an FCM service account silently skip chat fan-out instead
        // of throwing when authHeaders()/endpoint() try to mint a token.
        $tenant = tenant();
        if ($tenant !== null && ! $tenant->hasSecret('fcm.service_account_json')) {
            Log::warning('ChatPushNotifier: tenant has no FCM service account; skipping chat push.', [
                'tenant_id' => $tenant->id,
                'chat_id' => $chat->id,
                'message_id' => $message->id,
            ]);

            return;
        }

        $startedAt = microtime(true);
        $data = $this->buildDataPayload($chat, $message);

        $useTopics = (bool) config('notifications.chat.use_topics_for_all_members', true);

        // AC-UGC-3: the topic broadcast hits topic `chat_{id}` with no
        // per-recipient suppression, so a user-sent all-members message would
        // leak to anyone who blocked the sender. Only take the topic path for
        // ADMIN senders (admin content is not user-blockable); user senders
        // fall back to per-token fan-out, which applies the block filter.
        $senderIsAdmin = $message->sender_type === 'admin';

        if ($chat->is_all_members && $useTopics && $senderIsAdmin) {
            $this->sendToTopic($chat, $message, $data, $startedAt);

            return;
        }

        $this->sendToTokens($chat, $message, $data, $startedAt);
    }

    /**
     * @param  array<string,string>  $data
     */
    private function sendToTopic(Chat $chat, ChatMessage $message, array $data, float $startedAt): void
    {
        $topic = 'chat_'.$chat->id;

        try {
            $response = Http::withHeaders($this->push->authHeaders())
                ->timeout(10)
                ->post($this->push->endpoint(), [
                    'message' => [
                        'topic' => $topic,
                        'data' => $data,
                        'notification' => $this->buildOsFallbackNotification($data),
                        'android' => $this->androidBlock(),
                    ],
                ]);

            $this->logDispatch($chat, $message, 'topic', $response->successful() ? 1 : 0, $startedAt, [
                'topic' => $topic,
                'http_status' => $response->status(),
                'error' => $response->successful() ? null : $response->body(),
            ]);
        } catch (Throwable $e) {
            Log::warning('Chat FCM topic dispatch failed', [
                'chat_id' => $chat->id,
                'message_id' => $message->id,
                'topic' => $topic,
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * @param  array<string,string>  $data
     */
    private function sendToTokens(Chat $chat, ChatMessage $message, array $data, float $startedAt): void
    {
        $userIds = $this->eligibleRecipientIds($chat, $message);

        if (empty($userIds)) {
            $this->logDispatch($chat, $message, 'tokens', 0, $startedAt, ['reason' => 'no_recipients']);

            return;
        }

        $tokens = DeviceToken::query()
            ->whereIn('user_id', $userIds)
            ->where('is_active', true)
            ->pluck('token')
            ->all();

        if (empty($tokens)) {
            $this->logDispatch($chat, $message, 'tokens', 0, $startedAt, ['reason' => 'no_device_tokens']);

            return;
        }

        $notification = $this->buildOsFallbackNotification($data);
        $androidBlock = $this->androidBlock();

        $messages = array_map(static fn (string $token): array => [
            'token' => $token,
            'data' => $data,
            'notification' => $notification,
            'android' => $androidBlock,
        ], $tokens);

        $headers = $this->push->authHeaders();
        $endpoint = $this->push->endpoint();

        $sent = 0;
        $pruned = 0;

        foreach (array_chunk($messages, self::TOKEN_BATCH_SIZE) as $chunk) {
            try {
                // Pool responses come back in the same 0-based order as $chunk.
                // A per-request connection failure is returned as an exception
                // OBJECT in its slot (the pool does not throw for it), so we
                // must inspect each slot rather than assuming success.
                $responses = Http::pool(fn ($pool) => array_map(
                    fn (array $msg) => $pool->withHeaders($headers)
                        ->timeout(10)
                        ->post($endpoint, ['message' => $msg]),
                    $chunk
                ));
            } catch (Throwable $e) {
                Log::warning('Chat FCM token batch failed', [
                    'chat_id' => $chat->id,
                    'message_id' => $message->id,
                    'chunk_size' => count($chunk),
                    'error' => $e->getMessage(),
                ]);

                continue;
            }

            foreach ($chunk as $i => $msg) {
                $response = $responses[$i] ?? null;
                $token = (string) ($msg['token'] ?? '');

                // Transport failure for this single token (returned as an
                // exception object) — count it as not sent and move on.
                if ($response instanceof Throwable || $response === null) {
                    continue;
                }

                if ($response->successful()) {
                    $sent++;

                    continue;
                }

                // Prune tokens FCM reports as permanently undeliverable.
                if ($token !== '' && $this->push->isDeadTokenResponse($response)) {
                    $this->push->deactivateToken($token);
                    $pruned++;
                }
            }
        }

        // Log the ACTUAL number of successful sends, not the number attempted.
        $this->logDispatch($chat, $message, 'tokens', $sent, $startedAt, [
            'attempted' => count($tokens),
            'dead_tokens_pruned' => $pruned,
        ]);
    }

    /**
     * @return array<int>
     */
    private function eligibleRecipientIds(Chat $chat, ChatMessage $message): array
    {
        $chat->loadMissing('activeParticipants');

        $senderType = (string) $message->sender_type;
        $senderId = (int) ($message->sender_user_id ?? $message->sender_admin_id ?? 0);

        $resolved = $this->resolver->recipientIds($chat, $senderType, $senderId);
        $userIds = $resolved['users'] ?? [];

        if (empty($userIds)) {
            return [];
        }

        // AC-UGC-3: when the sender is a user, drop any recipient who blocked
        // the sender or whom the sender blocked (either direction). Applied here
        // — before the DeviceToken query — so no FCM call is built for them.
        if ($senderType === 'user' && $senderId > 0) {
            $hidden = array_flip($this->blocks->hiddenUserIds($senderId));
            $userIds = array_values(array_filter(
                $userIds,
                static fn (int $uid): bool => ! isset($hidden[$uid]),
            ));

            if (empty($userIds)) {
                return [];
            }
        }

        // Non-members are withheld from chat pushes (member-only category).
        // The all-members topic path is governed separately by which topics a
        // device subscribes to; this gate covers the per-token fan-out.
        return User::query()
            ->whereIn('id', $userIds)
            ->where('is_active', true)
            ->where('is_member', true)
            ->where('push_notifications_chat_enabled', true)
            ->pluck('id')
            ->all();
    }

    /**
     * Build the data-only FCM payload. Values are stringified per FCM requirements.
     *
     * @return array<string,string>
     */
    private function buildDataPayload(Chat $chat, ChatMessage $message): array
    {
        $previewChars = max(50, (int) config('notifications.chat.body_preview_chars', 200));
        $senderName = $this->senderName($message);
        $body = (string) ($message->body ?? '');

        if ($message->attachment_file_id && trim($body) === '') {
            $body = '📎 attachment';
        }

        $preview = mb_substr(trim($body), 0, $previewChars);

        return [
            'type' => 'chat_message',
            'chat_id' => (string) $chat->id,
            'message_id' => (string) $message->id,
            'chat_type' => (string) $chat->type,
            'is_all_members' => $chat->is_all_members ? 'true' : 'false',
            'sender_type' => (string) $message->sender_type,
            'sender_id' => (string) ($message->sender_user_id ?? $message->sender_admin_id ?? ''),
            'sender_name' => $senderName,
            'chat_name' => (string) ($chat->name ?? $senderName),
            'body_preview' => $preview,
            'has_attachment' => $message->attachment_file_id ? 'true' : 'false',
            'sent_at' => optional($message->created_at)->toIso8601String() ?? '',
            'product_id' => $message->product_listing_id ? (string) $message->product_listing_id : '',
            'product_name' => $message->product_listing_id && $message->productListing ? (string) $message->productListing->name : '',
            'product_image_url' => $message->product_listing_id && $message->productListing && $message->productListing->primaryImage
                ? (string) $message->productListing->primaryImage->url : '',
        ];
    }

    private function senderName(ChatMessage $message): string
    {
        $message->loadMissing(['senderUser:id,name', 'senderAdmin:id,name']);

        if ($message->sender_type === 'user') {
            return (string) ($message->senderUser?->name ?? '');
        }

        return (string) ($message->senderAdmin?->name ?? '');
    }

    /**
     * Title/body that the Android system renders when the app is killed or
     * backgrounded and the dart foreground handler cannot run. Foreground
     * handler ignores this block and renders its own notification from `data`.
     *
     * @param  array<string,string>  $data
     * @return array{title:string, body:string}
     */
    private function buildOsFallbackNotification(array $data): array
    {
        $chatType = (string) ($data['chat_type'] ?? 'dm');
        $senderName = (string) ($data['sender_name'] ?? '');
        $chatName = (string) ($data['chat_name'] ?? $senderName);
        $preview = (string) ($data['body_preview'] ?? '');

        $title = $chatType === 'group'
            ? ($chatName !== '' ? $chatName : __('chat.notification_title'))
            : ($senderName !== '' ? $senderName : __('chat.notification_title'));

        $body = $chatType === 'group' && $senderName !== ''
            ? "{$senderName}: {$preview}"
            : $preview;

        return ['title' => $title, 'body' => $body];
    }

    /**
     * @return array<string,mixed>
     */
    private function androidBlock(): array
    {
        return [
            'priority' => 'high',
            'notification' => [
                'sound' => 'default',
                'channel_id' => 'high_importance_channel',
                'icon' => 'ic_notification',
                'color' => '#1E88E5',
            ],
        ];
    }

    /**
     * @param  array<string,mixed>  $extra
     */
    private function logDispatch(Chat $chat, ChatMessage $message, string $route, int $recipientCount, float $startedAt, array $extra = []): void
    {
        Log::info('chat_fcm_dispatch', array_merge([
            'chat_id' => $chat->id,
            'message_id' => $message->id,
            'route' => $route,
            'recipient_count' => $recipientCount,
            'duration_ms' => (int) round((microtime(true) - $startedAt) * 1000),
        ], $extra));
    }
}
