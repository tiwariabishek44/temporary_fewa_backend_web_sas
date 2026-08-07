<?php

namespace Tests\Feature\Admin\Chat;

use App\Livewire\Admin\Chat\ChatReportQueue;
use App\Models\AdminUser;
use App\Models\ChatMessage;
use App\Models\ChatMessageReport;
use App\Models\Permission;
use App\Models\User;
use App\Services\Chat\ChatService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Livewire\Livewire;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * AC-UGC-6 (Apple Guideline 1.2 — moderation SLA tooling). The moderation queue
 * lets an admin ACTION a report within an SLA: delete the reported message
 * (redacted) or ban the reported / authoring user. Both stamp the report as
 * actioned with the reviewing admin + timestamp.
 */
class ChatReportQueueActionsTest extends TestCase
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

    /** @return array{0: ChatMessageReport, 1: ChatMessage, 2: User} */
    private function messageReport(string $body = 'reported body text'): array
    {
        $reporter = User::factory()->create(['name' => 'Reporter Person']);
        $author = User::factory()->create(['name' => 'Author Person']);
        $chat = app(ChatService::class)->createDm('user', $reporter->id, 'user', $author->id);
        /** @var ChatMessage $message */
        $message = app(ChatService::class)->sendMessage($chat, 'user', $author->id, null, ['body' => $body]);

        $report = ChatMessageReport::create([
            'chat_id' => $chat->id,
            'chat_message_id' => $message->id,
            'reporter_user_id' => $reporter->id,
            'reason' => 'spam',
            'status' => ChatMessageReport::STATUS_PENDING,
        ]);

        return [$report, $message, $author];
    }

    public function test_delete_reported_message_redacts_it_and_actions_report(): void
    {
        $admin = $this->admin(['chats.manage']);
        [$report, $message] = $this->messageReport('this is the original body');

        Livewire::actingAs($admin, 'admin')
            ->test(ChatReportQueue::class)
            ->call('deleteReportedMessage', $report->id);

        $message->refresh();
        $this->assertTrue($message->isRemoved());
        $this->assertSame($admin->id, $message->removed_by_admin_id);

        $report->refresh();
        $this->assertSame(ChatMessageReport::STATUS_ACTIONED, $report->status);
        $this->assertSame($admin->id, $report->reviewed_by_admin_id);
        $this->assertNotNull($report->reviewed_at);
    }

    public function test_delete_reported_message_requires_manage_permission(): void
    {
        $admin = $this->admin([]); // no permissions
        [$report, $message] = $this->messageReport();

        // The queue render() itself authorizes 'chats.manage', so a no-permission
        // admin is forbidden at mount — they never reach the action.
        Livewire::actingAs($admin, 'admin')
            ->test(ChatReportQueue::class)
            ->assertForbidden();

        $this->assertFalse($message->fresh()->isRemoved());
    }

    public function test_ban_reported_user_bans_message_author_and_actions_report(): void
    {
        $admin = $this->admin(['chats.manage']);
        [$report, , $author] = $this->messageReport();

        Livewire::actingAs($admin, 'admin')
            ->test(ChatReportQueue::class)
            ->call('banReportedUser', $report->id);

        $this->assertTrue($author->fresh()->isChatBanned());

        $report->refresh();
        $this->assertSame(ChatMessageReport::STATUS_ACTIONED, $report->status);
        $this->assertSame($admin->id, $report->reviewed_by_admin_id);
        $this->assertNotNull($report->reviewed_at);
    }

    public function test_ban_reported_user_bans_the_reported_user_on_a_user_report(): void
    {
        $admin = $this->admin(['chats.manage']);
        $reporter = User::factory()->create(['name' => 'Reporter Two']);
        $reported = User::factory()->create(['name' => 'Bad Actor User']);
        $report = ChatMessageReport::create([
            'reporter_user_id' => $reporter->id,
            'reported_user_id' => $reported->id,
            'reason' => 'harassment',
            'status' => ChatMessageReport::STATUS_PENDING,
        ]);

        Livewire::actingAs($admin, 'admin')
            ->test(ChatReportQueue::class)
            ->call('banReportedUser', $report->id);

        $this->assertTrue($reported->fresh()->isChatBanned());
        $this->assertFalse($reporter->fresh()->isChatBanned());
        $this->assertSame(ChatMessageReport::STATUS_ACTIONED, $report->fresh()->status);
    }
}
