<?php

namespace Tests\Unit\Services\Chat;

use App\Models\AdminUser;
use App\Models\ChatMessage;
use App\Models\User;
use App\Services\Chat\ChatModerationService;
use App\Services\Chat\ChatService;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * AC-UGC-6 (Apple Guideline 1.2 — moderation SLA tooling). Service-level proof
 * that an admin can (a) REMOVE an objectionable message — redacted in the API,
 * uncounted as unread, thread continuity preserved — and (b) BAN / unban a user
 * from the chat (UGC) surface.
 */
class ChatModerationServiceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        // Keep these tests independent of the content filter.
        config()->set('chat.moderation.enabled', false);
    }

    private function service(): ChatModerationService
    {
        return app(ChatModerationService::class);
    }

    private function dmWithMessage(string $body = 'objectionable content'): array
    {
        $sender = User::factory()->create(['name' => 'Sender']);
        $recipient = User::factory()->create(['name' => 'Recipient']);
        $chat = app(ChatService::class)->createDm('user', $sender->id, 'user', $recipient->id);

        /** @var ChatMessage $message */
        $message = app(ChatService::class)->sendMessage($chat, 'user', $sender->id, null, ['body' => $body]);

        return [$chat, $message, $sender, $recipient];
    }

    public function test_remove_message_stamps_removed_at_and_admin(): void
    {
        [, $message] = $this->dmWithMessage();
        $admin = AdminUser::factory()->create();

        $this->assertFalse($message->isRemoved());

        $this->service()->removeMessage($message, $admin);

        $message->refresh();
        $this->assertTrue($message->isRemoved());
        $this->assertNotNull($message->removed_at);
        $this->assertSame($admin->id, $message->removed_by_admin_id);
    }

    public function test_removed_message_is_redacted_in_messages_for_viewer(): void
    {
        [$chat, $message, , $recipient] = $this->dmWithMessage('this is the original body');
        $admin = AdminUser::factory()->create();

        $this->service()->removeMessage($message, $admin);

        $paginator = app(ChatService::class)->getMessagesForViewer($chat, 'user', $recipient->id, null, 50);
        $items = collect($paginator->items());

        // Thread continuity: the row is still returned (not dropped).
        $this->assertCount(1, $items);

        /** @var ChatMessage $returned */
        $returned = $items->first();
        $this->assertSame($message->id, $returned->id);
        // Body is the tombstone, not the original.
        $this->assertNotSame('this is the original body', $returned->body);
        $this->assertSame(__('chat.messages.removed'), $returned->body);
        // Attachment is nulled in the redacted projection.
        $this->assertNull($returned->attachment_file_id);
    }

    public function test_removed_message_is_not_counted_as_unread(): void
    {
        [, $message, , $recipient] = $this->dmWithMessage();

        // Before removal it counts as one unread for the recipient.
        $this->assertSame(1, app(ChatService::class)->getUnreadCountForUser($recipient->fresh()));

        $admin = AdminUser::factory()->create();
        $this->service()->removeMessage($message, $admin);

        $this->assertSame(0, app(ChatService::class)->getUnreadCountForUser($recipient->fresh()));
    }

    public function test_ban_user_sets_chat_banned_at_and_admin(): void
    {
        $user = User::factory()->create();
        $admin = AdminUser::factory()->create();

        $this->assertFalse($user->isChatBanned());

        $this->service()->banUser($user, $admin, 'harassment');

        $user->refresh();
        $this->assertTrue($user->isChatBanned());
        $this->assertNotNull($user->chat_banned_at);
        $this->assertSame($admin->id, $user->chat_banned_by_admin_id);
        $this->assertSame('harassment', $user->chat_ban_reason);
    }

    public function test_unban_user_clears_the_ban(): void
    {
        $user = User::factory()->create();
        $admin = AdminUser::factory()->create();

        $this->service()->banUser($user, $admin, 'spam');
        $this->assertTrue($user->fresh()->isChatBanned());

        $this->service()->unbanUser($user->fresh());

        $user->refresh();
        $this->assertFalse($user->isChatBanned());
        $this->assertNull($user->chat_banned_at);
        $this->assertNull($user->chat_banned_by_admin_id);
        $this->assertNull($user->chat_ban_reason);
    }
}
