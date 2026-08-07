<?php

namespace Tests\Unit\Services\Chat;

use App\Exceptions\Chat\ChatMessageBlockedException;
use App\Jobs\Chat\NotifyChatMessageJob;
use App\Models\ChatMessage;
use App\Models\User;
use App\Services\Chat\ChatService;
use Illuminate\Support\Facades\Bus;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * Service-level proof that ChatService::sendMessage() enforces the
 * content filter BEFORE persisting (AC-UGC-1). A blocked message must
 * never create a ChatMessage row and must never dispatch the push job.
 */
class ChatServiceModerationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Bus::fake([NotifyChatMessageJob::class]);
        // Pin a deterministic blocklist so the test is independent of the
        // shipped config/chat.php default list.
        config()->set('chat.moderation.enabled', true);
        config()->set('chat.moderation.blocklist', ['fuck', 'shit']);
    }

    public function test_banned_body_is_rejected_and_not_persisted(): void
    {
        $a = User::factory()->create();
        $b = User::factory()->create();
        $service = app(ChatService::class);

        $chat = $service->createDm('user', $a->id, 'user', $b->id);

        try {
            $service->sendMessage($chat, 'user', $a->id, null, ['body' => 'this is shit']);
            $this->fail('Expected ChatMessageBlockedException was not thrown.');
        } catch (ChatMessageBlockedException $e) {
            // expected
        }

        // No row persisted.
        $this->assertSame(0, ChatMessage::query()->count());
        // No push fan-out dispatched (observer never fired).
        Bus::assertNotDispatched(NotifyChatMessageJob::class);
    }

    public function test_clean_body_is_persisted_and_dispatches_job(): void
    {
        $a = User::factory()->create();
        $b = User::factory()->create();
        $service = app(ChatService::class);

        $chat = $service->createDm('user', $a->id, 'user', $b->id);
        $message = $service->sendMessage($chat, 'user', $a->id, null, ['body' => 'hello friend']);

        $this->assertSame(1, ChatMessage::query()->count());
        $this->assertSame('hello friend', $message->body);
        Bus::assertDispatchedTimes(NotifyChatMessageJob::class, 1);
    }

    public function test_disabled_moderation_lets_anything_through(): void
    {
        config()->set('chat.moderation.enabled', false);

        $a = User::factory()->create();
        $b = User::factory()->create();
        $service = app(ChatService::class);

        $chat = $service->createDm('user', $a->id, 'user', $b->id);
        $message = $service->sendMessage($chat, 'user', $a->id, null, ['body' => 'this is shit']);

        $this->assertSame(1, ChatMessage::query()->count());
        $this->assertSame('this is shit', $message->body);
    }
}
