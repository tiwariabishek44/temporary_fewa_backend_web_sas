<?php

namespace Tests\Feature\Chat;

use App\Jobs\Chat\NotifyChatMessageJob;
use App\Models\Chat;
use App\Models\ChatMessage;
use App\Models\ChatParticipant;
use App\Models\DeviceToken;
use App\Models\User;
use App\Services\Chat\BlockService;
use App\Services\Chat\ChatPushNotifier;
use App\Services\Notifications\PushNotifier;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * AC-UGC-3 push-delivery enforcement. A blocked user's chat content must NOT
 * be pushed to the blocker (or vice versa) — neither via the per-token
 * fan-out nor the all-members topic broadcast.
 */
class ChatPushBlockTest extends TestCase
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

        $this->app->instance(PushNotifier::class, new class extends PushNotifier
        {
            public function endpoint(): string
            {
                return 'https://fcm.googleapis.com/v1/projects/test-project/messages:send';
            }

            public function authHeaders(): array
            {
                return ['Authorization' => 'Bearer test-bearer', 'Content-Type' => 'application/json'];
            }
        });

        Http::fake([
            'https://fcm.googleapis.com/v1/projects/test-project/messages:send' => Http::response(['name' => 'ok'], 200),
        ]);

        Queue::fake([NotifyChatMessageJob::class]);
    }

    public function test_group_push_skips_recipient_who_blocked_the_sender(): void
    {
        // A blocked B. B posts in a group both are in → A must NOT be pushed.
        $blocker = User::factory()->create(['is_member' => true, 'push_notifications_chat_enabled' => true]);
        $sender = User::factory()->create(['is_member' => true, 'push_notifications_chat_enabled' => true]);
        $neutral = User::factory()->create(['is_member' => true, 'push_notifications_chat_enabled' => true]);

        DeviceToken::factory()->create(['user_id' => $blocker->id, 'token' => 'blocker-token', 'is_active' => true]);
        DeviceToken::factory()->create(['user_id' => $neutral->id, 'token' => 'neutral-token', 'is_active' => true]);

        app(BlockService::class)->block($blocker->id, $sender->id);

        $chat = $this->makeGroup([$blocker, $sender, $neutral]);
        $message = $this->makeMessage($chat, $sender, 'leaked?');

        app(ChatPushNotifier::class)->dispatch($chat, $message);

        // Blocker's token must NOT receive the push; neutral does.
        Http::assertNotSent(fn (Request $r) => ($r->data()['message']['token'] ?? null) === 'blocker-token');
        Http::assertSent(fn (Request $r) => ($r->data()['message']['token'] ?? null) === 'neutral-token');
    }

    public function test_group_push_skips_recipient_the_sender_blocked(): void
    {
        // Reverse direction: B blocked A. A posts → B must NOT be pushed.
        $sender = User::factory()->create(['is_member' => true, 'push_notifications_chat_enabled' => true]);
        $blockedByOther = User::factory()->create(['is_member' => true, 'push_notifications_chat_enabled' => true]);

        DeviceToken::factory()->create(['user_id' => $blockedByOther->id, 'token' => 'other-token', 'is_active' => true]);

        // blockedByOther blocked the sender; sender now posts.
        app(BlockService::class)->block($blockedByOther->id, $sender->id);

        $chat = $this->makeGroup([$sender, $blockedByOther]);
        $message = $this->makeMessage($chat, $sender, 'hi');

        app(ChatPushNotifier::class)->dispatch($chat, $message);

        Http::assertNotSent(fn (Request $r) => ($r->data()['message']['token'] ?? null) === 'other-token');
    }

    public function test_all_members_user_sender_uses_per_token_so_blocks_apply(): void
    {
        // is_all_members + topics enabled, but a USER sender must fall back to
        // per-token fan-out so the block filter can run (topic = no suppression).
        $sender = User::factory()->create(['is_member' => true, 'push_notifications_chat_enabled' => true]);
        $blocker = User::factory()->create(['is_member' => true, 'push_notifications_chat_enabled' => true]);
        $neutral = User::factory()->create(['is_member' => true, 'push_notifications_chat_enabled' => true]);

        DeviceToken::factory()->create(['user_id' => $blocker->id, 'token' => 'blocker-token', 'is_active' => true]);
        DeviceToken::factory()->create(['user_id' => $neutral->id, 'token' => 'neutral-token', 'is_active' => true]);

        app(BlockService::class)->block($blocker->id, $sender->id);

        $chat = $this->makeAllMembers($sender);
        $message = $this->makeMessage($chat, $sender, 'broadcast');

        app(ChatPushNotifier::class)->dispatch($chat, $message);

        // No topic call (would bypass blocks); per-token to neutral only.
        Http::assertNotSent(fn (Request $r) => array_key_exists('topic', $r->data()['message'] ?? []));
        Http::assertNotSent(fn (Request $r) => ($r->data()['message']['token'] ?? null) === 'blocker-token');
        Http::assertSent(fn (Request $r) => ($r->data()['message']['token'] ?? null) === 'neutral-token');
    }

    public function test_all_members_admin_sender_keeps_topic_broadcast(): void
    {
        // Admin-sent all-members content is not user-blockable → topic path stays.
        $admin = \App\Models\AdminUser::factory()->create();
        $sender = User::factory()->create(['is_member' => true, 'push_notifications_chat_enabled' => true]);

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

        $message = ChatMessage::create([
            'chat_id' => $chat->id,
            'sender_type' => 'admin',
            'sender_admin_id' => $admin->id,
            'body' => 'official notice',
        ]);

        app(ChatPushNotifier::class)->dispatch($chat, $message);

        Http::assertSent(fn (Request $r) => ($r->data()['message']['topic'] ?? null) === 'chat_'.$chat->id);
    }

    /**
     * @param  array<int, User>  $members
     */
    private function makeGroup(array $members): Chat
    {
        $chat = Chat::create([
            'type' => Chat::TYPE_GROUP,
            'name' => 'G',
            'created_by_type' => 'user',
            'created_by_user_id' => $members[0]->id,
            'is_active' => true,
        ]);

        foreach ($members as $u) {
            ChatParticipant::create([
                'chat_id' => $chat->id,
                'participant_type' => 'user',
                'user_id' => $u->id,
                'role' => ChatParticipant::ROLE_MEMBER,
                'joined_at' => now(),
            ]);
        }

        return $chat->fresh();
    }

    private function makeAllMembers(User $creator): Chat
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
