<?php

namespace Tests\Unit\Services\Chat;

use App\Exceptions\Chat\ChatUserBlockedException;
use App\Jobs\Chat\NotifyChatMessageJob;
use App\Models\ChatMessage;
use App\Models\User;
use App\Models\UserBlock;
use App\Services\Chat\BlockService;
use App\Services\Chat\ChatService;
use Illuminate\Support\Facades\Bus;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * AC-UGC-3 (Apple Guideline 1.2 — block a user). Verifies the bidirectional
 * block semantics at the service layer: block/unblock/list, the id-set
 * helpers, DM send rejection in BOTH directions, message-list hiding (group +
 * DM), and chat-list hiding of a blocked DM thread.
 */
class BlockServiceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        // The ChatMessageObserver queues NotifyChatMessageJob on every persisted
        // message. Fake it so these tests stay in the service layer.
        Bus::fake([NotifyChatMessageJob::class]);
    }

    // --- block / unblock / list ------------------------------------------

    public function test_block_creates_a_row(): void
    {
        $a = User::factory()->create();
        $b = User::factory()->create();

        app(BlockService::class)->block($a->id, $b->id);

        $this->assertDatabaseHas('user_blocks', [
            'blocker_user_id' => $a->id,
            'blocked_user_id' => $b->id,
        ]);
    }

    public function test_block_is_idempotent(): void
    {
        $a = User::factory()->create();
        $b = User::factory()->create();
        $service = app(BlockService::class);

        $service->block($a->id, $b->id);
        $service->block($a->id, $b->id);

        $this->assertSame(1, UserBlock::query()
            ->where('blocker_user_id', $a->id)
            ->where('blocked_user_id', $b->id)
            ->count());
    }

    public function test_unblock_removes_the_row(): void
    {
        $a = User::factory()->create();
        $b = User::factory()->create();
        $service = app(BlockService::class);

        $service->block($a->id, $b->id);
        $service->unblock($a->id, $b->id);

        $this->assertDatabaseMissing('user_blocks', [
            'blocker_user_id' => $a->id,
            'blocked_user_id' => $b->id,
        ]);
    }

    public function test_blocked_user_ids_returns_only_ids_viewer_blocked(): void
    {
        $a = User::factory()->create();
        $b = User::factory()->create();
        $c = User::factory()->create();
        $service = app(BlockService::class);

        $service->block($a->id, $b->id);
        // c blocked a — that must NOT appear in a's blockedUserIds.
        $service->block($c->id, $a->id);

        $this->assertSame([$b->id], $service->blockedUserIds($a->id));
    }

    public function test_blocked_by_user_ids_returns_only_ids_who_blocked_viewer(): void
    {
        $a = User::factory()->create();
        $b = User::factory()->create();
        $c = User::factory()->create();
        $service = app(BlockService::class);

        // a blocked b (not relevant to blockedBy), c blocked a (relevant).
        $service->block($a->id, $b->id);
        $service->block($c->id, $a->id);

        $this->assertSame([$c->id], $service->blockedByUserIds($a->id));
    }

    public function test_is_blocked_between_is_symmetric(): void
    {
        $a = User::factory()->create();
        $b = User::factory()->create();
        $c = User::factory()->create();
        $service = app(BlockService::class);

        $service->block($a->id, $b->id);

        // Either direction counts.
        $this->assertTrue($service->isBlockedBetween($a->id, $b->id));
        $this->assertTrue($service->isBlockedBetween($b->id, $a->id));
        // Unrelated pair is not blocked.
        $this->assertFalse($service->isBlockedBetween($a->id, $c->id));
    }

    // --- DM send rejection (bidirectional) -------------------------------

    public function test_dm_send_rejected_when_sender_blocked_recipient(): void
    {
        $a = User::factory()->create();
        $b = User::factory()->create();
        $chat = app(ChatService::class)->createDm('user', $a->id, 'user', $b->id);

        app(BlockService::class)->block($a->id, $b->id);

        $this->expectException(ChatUserBlockedException::class);
        try {
            app(ChatService::class)->sendMessage($chat, 'user', $a->id, null, ['body' => 'hi']);
        } finally {
            // No row persisted, no push fan-out.
            $this->assertSame(0, ChatMessage::query()->where('chat_id', $chat->id)->count());
            Bus::assertNotDispatched(NotifyChatMessageJob::class);
        }
    }

    public function test_dm_send_rejected_in_reverse_direction(): void
    {
        $a = User::factory()->create();
        $b = User::factory()->create();
        $chat = app(ChatService::class)->createDm('user', $a->id, 'user', $b->id);

        // a blocked b; now b tries to message a — must also be rejected.
        app(BlockService::class)->block($a->id, $b->id);

        $this->expectException(ChatUserBlockedException::class);
        try {
            app(ChatService::class)->sendMessage($chat, 'user', $b->id, null, ['body' => 'hey']);
        } finally {
            $this->assertSame(0, ChatMessage::query()->where('chat_id', $chat->id)->count());
        }
    }

    public function test_dm_send_allowed_for_unblocked_pair(): void
    {
        $a = User::factory()->create();
        $b = User::factory()->create();
        $chat = app(ChatService::class)->createDm('user', $a->id, 'user', $b->id);

        $message = app(ChatService::class)->sendMessage($chat, 'user', $a->id, null, ['body' => 'hi']);

        $this->assertDatabaseHas('chat_messages', ['id' => $message->id]);
    }

    // --- message-list hiding (group, both directions) --------------------

    public function test_group_message_list_hides_blocked_authors_both_directions(): void
    {
        $viewer = User::factory()->create();
        $blockedByViewer = User::factory()->create();
        $blockerOfViewer = User::factory()->create();
        $neutral = User::factory()->create();
        $chatService = app(ChatService::class);
        $blockService = app(BlockService::class);

        // Build a group chat with all four members.
        $admin = \App\Models\AdminUser::factory()->create();
        $chat = \App\Models\Chat::create([
            'type' => \App\Models\Chat::TYPE_GROUP,
            'name' => 'G',
            'created_by_type' => 'admin',
            'created_by_admin_id' => $admin->id,
            'is_active' => true,
        ]);
        foreach ([$viewer, $blockedByViewer, $blockerOfViewer, $neutral] as $u) {
            \App\Models\ChatParticipant::create([
                'chat_id' => $chat->id,
                'participant_type' => 'user',
                'user_id' => $u->id,
                'role' => \App\Models\ChatParticipant::ROLE_MEMBER,
                'joined_at' => now(),
            ]);
        }

        $blockService->block($viewer->id, $blockedByViewer->id); // viewer → blockedByViewer
        $blockService->block($blockerOfViewer->id, $viewer->id); // blockerOfViewer → viewer

        $msgFromBlocked = $chatService->sendMessage($chat, 'user', $blockedByViewer->id, null, ['body' => 'from blocked']);
        $msgFromBlocker = $chatService->sendMessage($chat, 'user', $blockerOfViewer->id, null, ['body' => 'from blocker']);
        $msgFromNeutral = $chatService->sendMessage($chat, 'user', $neutral->id, null, ['body' => 'from neutral']);

        // Viewer must NOT see either blocked party's messages, but sees neutral's.
        $viewerIds = $chatService->getMessagesForViewer($chat, 'user', $viewer->id, null, 50)
            ->pluck('id')->all();
        $this->assertNotContains($msgFromBlocked->id, $viewerIds);
        $this->assertNotContains($msgFromBlocker->id, $viewerIds);
        $this->assertContains($msgFromNeutral->id, $viewerIds);

        // The blocker-of-viewer must NOT see the viewer's messages (reverse dir).
        $msgFromViewer = $chatService->sendMessage($chat, 'user', $viewer->id, null, ['body' => 'from viewer']);
        $blockerIds = $chatService->getMessagesForViewer($chat, 'user', $blockerOfViewer->id, null, 50)
            ->pluck('id')->all();
        $this->assertNotContains($msgFromViewer->id, $blockerIds);

        // A neutral observer still sees everything.
        $neutralIds = $chatService->getMessagesForViewer($chat, 'user', $neutral->id, null, 50)
            ->pluck('id')->all();
        $this->assertContains($msgFromBlocked->id, $neutralIds);
        $this->assertContains($msgFromBlocker->id, $neutralIds);
        $this->assertContains($msgFromViewer->id, $neutralIds);
    }

    public function test_unread_count_excludes_messages_from_blocked_users(): void
    {
        $viewer = User::factory()->create();
        $other = User::factory()->create();
        $chatService = app(ChatService::class);
        $blockService = app(BlockService::class);

        $chat = $chatService->createDm('user', $viewer->id, 'user', $other->id);
        $chatService->sendMessage($chat, 'user', $other->id, null, ['body' => 'unread 1']);

        // Before blocking, the message counts as unread for the viewer.
        $this->assertSame(1, $chatService->getUnreadCountForUser($viewer));

        // After blocking $other, their message no longer contributes.
        $blockService->block($viewer->id, $other->id);
        $this->assertSame(0, $chatService->getUnreadCountForUser($viewer->fresh()));
    }

    // --- chat-list hiding -------------------------------------------------

    public function test_blocked_dm_thread_is_hidden_from_chat_list(): void
    {
        $a = User::factory()->create();
        $b = User::factory()->create();
        $c = User::factory()->create();
        $chatService = app(ChatService::class);
        $blockService = app(BlockService::class);

        $blockedChat = $chatService->createDm('user', $a->id, 'user', $b->id);
        $chatService->sendMessage($blockedChat, 'user', $a->id, null, ['body' => 'hi b']);

        $visibleChat = $chatService->createDm('user', $a->id, 'user', $c->id);
        $chatService->sendMessage($visibleChat, 'user', $a->id, null, ['body' => 'hi c']);

        $blockService->block($a->id, $b->id);

        $chatIds = collect($chatService->listChatsForUser($a, null, 20)->items())
            ->pluck('id')->all();

        $this->assertNotContains($blockedChat->id, $chatIds);
        $this->assertContains($visibleChat->id, $chatIds);
    }
}
