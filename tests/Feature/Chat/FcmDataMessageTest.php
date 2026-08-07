<?php

namespace Tests\Feature\Chat;

use App\Jobs\Chat\NotifyChatMessageJob;
use App\Models\Chat;
use App\Models\ChatMessage;
use App\Models\ChatParticipant;
use App\Models\DeviceToken;
use App\Models\File;
use App\Models\User;
use App\Services\Chat\ChatPushNotifier;
use App\Services\Notifications\PushNotifier;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * Exercises the outbound FCM payload shape produced by ChatPushNotifier.
 *
 * The tenant-aware PushNotifier::endpoint()/authHeaders() pair is stubbed via
 * container binding so the test runs without a real Google service-account
 * token — only the HTTP layer is asserted on.
 */
class FcmDataMessageTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'notifications.fcm.project_id' => 'test-project',
            'notifications.chat.body_preview_chars' => 200,
            'notifications.chat.use_topics_for_all_members' => true,
        ]);

        // Replace PushNotifier with a stub that returns the canned endpoint /
        // headers ChatPushNotifier expects, without minting a real OAuth token.
        $this->app->instance(PushNotifier::class, new class extends PushNotifier
        {
            public function endpoint(): string
            {
                return 'https://fcm.googleapis.com/v1/projects/test-project/messages:send';
            }

            public function authHeaders(): array
            {
                return [
                    'Authorization' => 'Bearer test-bearer',
                    'Content-Type' => 'application/json',
                ];
            }
        });

        Http::fake([
            'https://fcm.googleapis.com/v1/projects/test-project/messages:send' => Http::response(['name' => 'projects/test/messages/1'], 200),
        ]);

        // Suppress the ChatMessageObserver-queued NotifyChatMessageJob so each
        // test exercises ChatPushNotifier::dispatch exactly once.
        Queue::fake([NotifyChatMessageJob::class]);
    }

    public function test_dm_sends_data_only_payload_per_token(): void
    {
        $sender = User::factory()->create(['push_notifications_chat_enabled' => true]);
        $recipient = User::factory()->create(['is_member' => true, 'push_notifications_chat_enabled' => true]);

        DeviceToken::factory()->create(['user_id' => $recipient->id, 'token' => 'recipient-token', 'is_active' => true]);
        DeviceToken::factory()->create(['user_id' => $sender->id, 'token' => 'sender-token', 'is_active' => true]);

        $chat = $this->makeDirectChat($sender, $recipient);
        $message = $this->makeMessage($chat, $sender, 'Hello there');

        app(ChatPushNotifier::class)->dispatch($chat, $message);

        Http::assertSent(function (Request $request) use ($message): bool {
            $body = $request->data();
            $msg = $body['message'] ?? [];

            return ($msg['token'] ?? null) === 'recipient-token'
                && ($msg['data']['type'] ?? null) === 'chat_message'
                && ($msg['data']['message_id'] ?? null) === (string) $message->id
                && ($msg['data']['body_preview'] ?? null) === 'Hello there'
                // OS-fallback notification block carries title/body for backgrounded delivery.
                && is_array($msg['notification'] ?? null)
                && ($msg['notification']['body'] ?? null) === 'Hello there';
        });

        // Sender's own token must NOT be sent to.
        Http::assertNotSent(fn (Request $r) => ($r->data()['message']['token'] ?? null) === 'sender-token');

        Http::assertSentCount(1);
    }

    public function test_all_members_admin_message_routes_to_single_topic_call(): void
    {
        // The topic broadcast carries no per-recipient suppression, so it is
        // reserved for ADMIN-sent all-members content (not user-blockable).
        // AC-UGC-3 routes USER-sent all-members messages to per-token instead.
        $admin = \App\Models\AdminUser::factory()->create();

        // Create three users with active device tokens — none should receive an
        // individual per-token call when the topic path is taken.
        for ($i = 0; $i < 3; $i++) {
            $u = User::factory()->create(['push_notifications_chat_enabled' => true]);
            DeviceToken::factory()->create(['user_id' => $u->id, 'is_active' => true]);
        }

        $chat = $this->makeAllMembersChatByAdmin($admin);
        $message = ChatMessage::create([
            'chat_id' => $chat->id,
            'sender_type' => 'admin',
            'sender_admin_id' => $admin->id,
            'body' => 'Broadcast',
        ]);

        app(ChatPushNotifier::class)->dispatch($chat, $message);

        Http::assertSent(function (Request $request) use ($chat): bool {
            $msg = $request->data()['message'] ?? [];

            return ($msg['topic'] ?? null) === 'chat_'.$chat->id
                && ! array_key_exists('token', $msg)
                && ($msg['data']['is_all_members'] ?? null) === 'true';
        });

        Http::assertSentCount(1);
    }

    public function test_all_members_user_message_falls_back_to_per_token_for_block_filtering(): void
    {
        // AC-UGC-3: a USER-sent all-members message must NOT use the topic
        // broadcast (which can't honor blocks) — it fans out per-token instead.
        $sender = User::factory()->create(['push_notifications_chat_enabled' => true]);
        $recipient = User::factory()->create(['is_member' => true, 'push_notifications_chat_enabled' => true]);
        DeviceToken::factory()->create(['user_id' => $recipient->id, 'token' => 'rcpt', 'is_active' => true]);

        $chat = $this->makeAllMembersChat($sender);
        $message = $this->makeMessage($chat, $sender, 'Broadcast');

        app(ChatPushNotifier::class)->dispatch($chat, $message);

        Http::assertNotSent(fn (Request $r) => array_key_exists('topic', $r->data()['message'] ?? []));
        Http::assertSent(fn (Request $r) => ($r->data()['message']['token'] ?? null) === 'rcpt');
    }

    public function test_all_members_chat_falls_back_to_per_token_when_topic_flag_disabled(): void
    {
        config(['notifications.chat.use_topics_for_all_members' => false]);

        $sender = User::factory()->create(['push_notifications_chat_enabled' => true]);

        $r1 = User::factory()->create(['is_member' => true, 'push_notifications_chat_enabled' => true]);
        $r2 = User::factory()->create(['is_member' => true, 'push_notifications_chat_enabled' => true]);
        DeviceToken::factory()->create(['user_id' => $r1->id, 'token' => 't1']);
        DeviceToken::factory()->create(['user_id' => $r2->id, 'token' => 't2']);

        $chat = $this->makeAllMembersChat($sender);
        $message = $this->makeMessage($chat, $sender, 'Hi');

        app(ChatPushNotifier::class)->dispatch($chat, $message);

        // Two recipients = two HTTP calls, no topic call.
        Http::assertSentCount(2);
        Http::assertNotSent(fn (Request $r) => array_key_exists('topic', $r->data()['message'] ?? []));
    }

    public function test_user_with_chat_push_disabled_is_skipped(): void
    {
        $sender = User::factory()->create(['push_notifications_chat_enabled' => true]);
        $optOut = User::factory()->create(['is_member' => true, 'push_notifications_chat_enabled' => false]);
        DeviceToken::factory()->create(['user_id' => $optOut->id, 'token' => 'opt-out-token']);

        $chat = $this->makeDirectChat($sender, $optOut);
        $message = $this->makeMessage($chat, $sender, 'Should not arrive');

        app(ChatPushNotifier::class)->dispatch($chat, $message);

        Http::assertNothingSent();
    }

    public function test_long_body_is_truncated_to_configured_preview_length(): void
    {
        config(['notifications.chat.body_preview_chars' => 50]);

        $sender = User::factory()->create(['push_notifications_chat_enabled' => true]);
        $recipient = User::factory()->create(['is_member' => true, 'push_notifications_chat_enabled' => true]);
        DeviceToken::factory()->create(['user_id' => $recipient->id, 'token' => 'rcpt']);

        $longBody = str_repeat('abc ', 100);
        $chat = $this->makeDirectChat($sender, $recipient);
        $message = $this->makeMessage($chat, $sender, $longBody);

        app(ChatPushNotifier::class)->dispatch($chat, $message);

        Http::assertSent(function (Request $request): bool {
            $preview = $request->data()['message']['data']['body_preview'] ?? '';

            return mb_strlen($preview) === 50;
        });
    }

    public function test_attachment_only_message_uses_paperclip_placeholder(): void
    {
        $sender = User::factory()->create(['push_notifications_chat_enabled' => true]);
        $recipient = User::factory()->create(['is_member' => true, 'push_notifications_chat_enabled' => true]);
        DeviceToken::factory()->create(['user_id' => $recipient->id, 'token' => 'rcpt']);

        $file = File::factory()->create();
        $chat = $this->makeDirectChat($sender, $recipient);
        $message = ChatMessage::create([
            'chat_id' => $chat->id,
            'sender_type' => 'user',
            'sender_user_id' => $sender->id,
            'body' => '',
            'attachment_file_id' => $file->id,
        ]);

        app(ChatPushNotifier::class)->dispatch($chat, $message);

        Http::assertSent(function (Request $request): bool {
            $data = $request->data()['message']['data'] ?? [];

            return ($data['has_attachment'] ?? null) === 'true'
                && str_contains($data['body_preview'] ?? '', 'attachment');
        });
    }

    private function makeDirectChat(User $a, User $b): Chat
    {
        $chat = Chat::create([
            'type' => Chat::TYPE_DM,
            'created_by_type' => 'user',
            'created_by_user_id' => $a->id,
            'is_active' => true,
        ]);

        ChatParticipant::create([
            'chat_id' => $chat->id,
            'participant_type' => 'user',
            'user_id' => $a->id,
            'role' => ChatParticipant::ROLE_MEMBER,
            'joined_at' => now(),
        ]);
        ChatParticipant::create([
            'chat_id' => $chat->id,
            'participant_type' => 'user',
            'user_id' => $b->id,
            'role' => ChatParticipant::ROLE_MEMBER,
            'joined_at' => now(),
        ]);

        return $chat->fresh();
    }

    private function makeAllMembersChat(User $creator): Chat
    {
        $chat = Chat::create([
            'type' => Chat::TYPE_GROUP,
            'name' => 'All Members',
            'created_by_type' => 'user',
            'created_by_user_id' => $creator->id,
            'is_active' => true,
            'is_all_members' => true,
        ]);

        ChatParticipant::create([
            'chat_id' => $chat->id,
            'participant_type' => 'user',
            'user_id' => $creator->id,
            'role' => ChatParticipant::ROLE_OWNER,
            'joined_at' => now(),
        ]);

        return $chat->fresh();
    }

    private function makeAllMembersChatByAdmin(\App\Models\AdminUser $admin): Chat
    {
        $chat = Chat::create([
            'type' => Chat::TYPE_GROUP,
            'name' => 'All Members',
            'created_by_type' => 'admin',
            'created_by_admin_id' => $admin->id,
            'is_active' => true,
            'is_all_members' => true,
        ]);

        ChatParticipant::create([
            'chat_id' => $chat->id,
            'participant_type' => 'admin',
            'admin_user_id' => $admin->id,
            'role' => ChatParticipant::ROLE_OWNER,
            'joined_at' => now(),
        ]);

        return $chat->fresh();
    }

    private function makeMessage(Chat $chat, User $sender, string $body): ChatMessage
    {
        return ChatMessage::create([
            'chat_id' => $chat->id,
            'sender_type' => 'user',
            'sender_user_id' => $sender->id,
            'body' => $body,
        ]);
    }
}
