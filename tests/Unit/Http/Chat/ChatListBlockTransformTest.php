<?php

namespace Tests\Unit\Http\Chat;

use App\Http\Controllers\Api\V1\Chat\ChatController;
use App\Jobs\Chat\NotifyChatMessageJob;
use App\Models\Chat;
use App\Models\User;
use App\Services\Chat\BlockService;
use App\Services\Chat\ChatService;
use Illuminate\Support\Facades\Bus;
use ReflectionMethod;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * AC-UGC-3 chat-list serialization. Verifies ChatController::transformChat()
 * does not leak a blocked author's content into the list payload:
 *   - unread_count excludes blocked-author messages.
 *   - latest_message preview is nulled when its author is blocked.
 *
 * transformChat() is private; exercised via reflection so the assertion binds
 * to the exact serialization the API emits (and fails if the filter is removed).
 */
class ChatListBlockTransformTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Bus::fake([NotifyChatMessageJob::class]);
    }

    private function transform(User $viewer, Chat $chat): array
    {
        $controller = app(ChatController::class);
        $method = new ReflectionMethod($controller, 'transformChat');
        $method->setAccessible(true);

        // Reload with the same eager-loads the index path uses.
        $chat = Chat::query()
            ->with(['latestMessage', 'activeParticipants.user:id,name', 'activeParticipants.adminUser:id,name'])
            ->findOrFail($chat->id);

        return $method->invoke($controller, $chat, $viewer->id);
    }

    public function test_unread_count_excludes_blocked_author_messages(): void
    {
        $viewer = User::factory()->create();
        $other = User::factory()->create();
        $chatService = app(ChatService::class);

        $chat = $chatService->createDm('user', $viewer->id, 'user', $other->id);
        $chatService->sendMessage($chat, 'user', $other->id, null, ['body' => 'm1']);
        $chatService->sendMessage($chat, 'user', $other->id, null, ['body' => 'm2']);

        // Before blocking: both unread.
        $this->assertSame(2, $this->transform($viewer, $chat)['unread_count']);

        app(BlockService::class)->block($viewer->id, $other->id);

        // After blocking: none counted.
        $this->assertSame(0, $this->transform($viewer->fresh(), $chat)['unread_count']);
    }

    public function test_latest_message_preview_nulled_when_author_blocked(): void
    {
        $viewer = User::factory()->create();
        $other = User::factory()->create();
        $chatService = app(ChatService::class);

        $chat = $chatService->createDm('user', $viewer->id, 'user', $other->id);
        $chatService->sendMessage($chat, 'user', $other->id, null, ['body' => 'secret']);

        // Before blocking: preview present.
        $this->assertNotNull($this->transform($viewer, $chat)['latest_message']);

        app(BlockService::class)->block($viewer->id, $other->id);

        // After blocking: the blocked author's message must not be exposed.
        $this->assertNull($this->transform($viewer->fresh(), $chat)['latest_message']);
    }

    public function test_latest_message_preserved_for_unblocked_author(): void
    {
        $viewer = User::factory()->create();
        $other = User::factory()->create();
        $chatService = app(ChatService::class);

        $chat = $chatService->createDm('user', $viewer->id, 'user', $other->id);
        $chatService->sendMessage($chat, 'user', $other->id, null, ['body' => 'visible']);

        $payload = $this->transform($viewer, $chat);
        $this->assertNotNull($payload['latest_message']);
        $this->assertSame('visible', $payload['latest_message']['body']);
    }
}
