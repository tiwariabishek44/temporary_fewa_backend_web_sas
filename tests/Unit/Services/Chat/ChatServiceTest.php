<?php

namespace Tests\Unit\Services\Chat;

use App\Jobs\Chat\NotifyChatMessageJob;
use App\Models\User;
use App\Services\Chat\ChatService;
use Illuminate\Support\Facades\Bus;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class ChatServiceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        // The ChatMessageObserver dispatches NotifyChatMessageJob via the
        // queue every time a message is persisted. Fake it so unit tests
        // exercise ChatService without crossing into the push pipeline.
        Bus::fake([NotifyChatMessageJob::class]);
    }

    public function test_create_dm_marks_chat_active(): void
    {
        $a = User::factory()->create();
        $b = User::factory()->create();

        $chat = app(ChatService::class)->createDm('user', $a->id, 'user', $b->id);

        $this->assertTrue((bool) $chat->is_active);
    }

    public function test_create_dm_returns_existing_chat_instead_of_duplicating(): void
    {
        $a = User::factory()->create();
        $b = User::factory()->create();
        $service = app(ChatService::class);

        $first = $service->createDm('user', $a->id, 'user', $b->id);
        $second = $service->createDm('user', $a->id, 'user', $b->id);

        $this->assertSame($first->id, $second->id);
    }

    public function test_unread_count_includes_messages_from_other_party(): void
    {
        $a = User::factory()->create();
        $b = User::factory()->create();
        $service = app(ChatService::class);

        $chat = $service->createDm('user', $a->id, 'user', $b->id);
        $service->sendMessage($chat, 'user', $b->id, null, ['body' => 'hi']);

        $this->assertSame(1, $service->getUnreadCountForUser($a));
        $this->assertSame(0, $service->getUnreadCountForUser($b));
    }

    public function test_unread_count_excludes_users_own_messages_after_mark_read(): void
    {
        $a = User::factory()->create();
        $b = User::factory()->create();
        $service = app(ChatService::class);

        $chat = $service->createDm('user', $a->id, 'user', $b->id);
        $service->sendMessage($chat, 'user', $b->id, null, ['body' => 'hi']);
        $service->markRead($chat, 'user', $a->id);
        $service->sendMessage($chat, 'user', $a->id, null, ['body' => 'hi back']);

        // A sent the most recent message — they should not see their own message as unread.
        $this->assertSame(0, $service->getUnreadCountForUser($a));
        $this->assertSame(1, $service->getUnreadCountForUser($b));
    }

    public function test_unread_count_zero_when_only_own_messages_exist_before_first_read(): void
    {
        $a = User::factory()->create();
        $b = User::factory()->create();
        $service = app(ChatService::class);

        $chat = $service->createDm('user', $a->id, 'user', $b->id);
        $service->sendMessage($chat, 'user', $a->id, null, ['body' => 'hello']);

        // A's never-read participant row would previously count own message as unread.
        $this->assertSame(0, $service->getUnreadCountForUser($a));
        $this->assertSame(1, $service->getUnreadCountForUser($b));
    }

    public function test_send_message_queues_chat_notification_job_once(): void
    {
        $sender = User::factory()->create();
        $recipient = User::factory()->create();
        $service = app(ChatService::class);

        $chat = $service->createDm('user', $sender->id, 'user', $recipient->id);
        $message = $service->sendMessage($chat, 'user', $sender->id, null, ['body' => 'hello']);

        // The observer fires once per persisted ChatMessage — fan-out to
        // individual recipients happens inside ChatPushNotifier (covered by
        // tests/Feature/Chat/FcmDataMessageTest).
        Bus::assertDispatchedTimes(NotifyChatMessageJob::class, 1);
        Bus::assertDispatched(NotifyChatMessageJob::class, fn (NotifyChatMessageJob $job): bool => $job->chatMessageId === $message->id);
    }
}
