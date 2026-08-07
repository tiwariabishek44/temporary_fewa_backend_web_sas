<?php

namespace Tests\Feature\Admin\Chat;

use App\Livewire\Admin\Chat\ChatDetail;
use App\Models\AdminUser;
use App\Models\ChatMessage;
use App\Models\Permission;
use App\Models\User;
use App\Services\Chat\ChatService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Livewire\Livewire;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * AC-UGC-6 — per-message admin removal from the chat viewer (Apple Guideline
 * 1.2). An admin viewing a thread can remove an objectionable message; it is
 * redacted (removed_at stamped) and the moderating admin is recorded.
 */
class ChatDetailModerationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        config()->set('chat.moderation.enabled', false);
    }

    private function admin(array $permissions): AdminUser
    {
        $admin = AdminUser::factory()->create(['is_active' => true]);
        $admin->permissions()->attach(
            collect($permissions)
                ->map(fn ($name) => Permission::where('name', $name)->value('id'))
                ->filter()
        );

        return $admin;
    }

    /** @return array{0: \App\Models\Chat, 1: ChatMessage} */
    private function chatWithMessage(): array
    {
        $a = User::factory()->create();
        $b = User::factory()->create();
        $chat = app(ChatService::class)->createDm('user', $a->id, 'user', $b->id);
        /** @var ChatMessage $message */
        $message = app(ChatService::class)->sendMessage($chat, 'user', $a->id, null, ['body' => 'objectionable text']);

        return [$chat, $message];
    }

    public function test_remove_message_redacts_it(): void
    {
        $admin = $this->admin(['chats.manage']);
        [$chat, $message] = $this->chatWithMessage();

        Livewire::actingAs($admin, 'admin')
            ->test(ChatDetail::class, ['chat' => $chat])
            ->call('removeMessage', $message->id);

        $message->refresh();
        $this->assertTrue($message->isRemoved());
        $this->assertSame($admin->id, $message->removed_by_admin_id);
    }

    public function test_remove_message_requires_manage_permission(): void
    {
        $admin = $this->admin([]); // no permissions
        [$chat, $message] = $this->chatWithMessage();

        Livewire::actingAs($admin, 'admin')
            ->test(ChatDetail::class, ['chat' => $chat])
            ->call('removeMessage', $message->id)
            ->assertForbidden();

        $this->assertFalse($message->fresh()->isRemoved());
    }
}
