<?php

namespace Tests\Feature\Admin\Chat;

use App\Livewire\Admin\Chat\ChatReportQueue;
use App\Models\AdminUser;
use App\Models\Chat;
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
 * AC-UGC-2 (Apple Guideline 1.2). The moderation queue surfaces user reports to
 * an admin and lets them triage (mark reviewed / dismiss). Delete-message and
 * ban-user actions are a SEPARATE clause and are deliberately NOT exercised
 * here.
 */
class ChatReportQueueTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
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

    private function reportedMessage(string $body = 'reported body text'): ChatMessageReport
    {
        $reporter = User::factory()->create(['name' => 'Reporter Person']);
        $author = User::factory()->create(['name' => 'Author Person']);
        $chat = app(ChatService::class)->createDm('user', $reporter->id, 'user', $author->id);
        /** @var ChatMessage $message */
        $message = $chat->messages()->create([
            'sender_type' => 'user',
            'sender_user_id' => $author->id,
            'body' => $body,
        ]);

        return ChatMessageReport::create([
            'chat_id' => $chat->id,
            'chat_message_id' => $message->id,
            'reporter_user_id' => $reporter->id,
            'reason' => 'spam',
            'status' => ChatMessageReport::STATUS_PENDING,
        ]);
    }

    public function test_manage_permission_is_required(): void
    {
        $admin = $this->admin([]); // no permissions

        Livewire::actingAs($admin, 'admin')
            ->test(ChatReportQueue::class)
            ->assertForbidden();
    }

    public function test_lists_pending_reports_with_reporter_and_body(): void
    {
        $admin = $this->admin(['chats.manage']);
        $this->reportedMessage('this is the reported message body');

        Livewire::actingAs($admin, 'admin')
            ->test(ChatReportQueue::class)
            ->assertSee('Reporter Person')
            ->assertSee('this is the reported message body');
    }

    public function test_can_filter_by_status(): void
    {
        $admin = $this->admin(['chats.manage']);
        $pending = $this->reportedMessage('pending body here');
        $reviewed = $this->reportedMessage('reviewed body here');
        $reviewed->update(['status' => ChatMessageReport::STATUS_REVIEWED]);

        Livewire::actingAs($admin, 'admin')
            ->test(ChatReportQueue::class)
            ->set('filterStatus', ChatMessageReport::STATUS_PENDING)
            ->assertSee('pending body here')
            ->assertDontSee('reviewed body here');
    }

    public function test_mark_reviewed_transitions_status_and_stamps_reviewer(): void
    {
        $admin = $this->admin(['chats.manage']);
        $report = $this->reportedMessage();

        Livewire::actingAs($admin, 'admin')
            ->test(ChatReportQueue::class)
            ->call('markReviewed', $report->id);

        $report->refresh();
        $this->assertSame(ChatMessageReport::STATUS_REVIEWED, $report->status);
        $this->assertSame($admin->id, $report->reviewed_by_admin_id);
        $this->assertNotNull($report->reviewed_at);
    }

    public function test_dismiss_transitions_status_and_stamps_reviewer(): void
    {
        $admin = $this->admin(['chats.manage']);
        $report = $this->reportedMessage();

        Livewire::actingAs($admin, 'admin')
            ->test(ChatReportQueue::class)
            ->call('dismiss', $report->id);

        $report->refresh();
        $this->assertSame(ChatMessageReport::STATUS_DISMISSED, $report->status);
        $this->assertSame($admin->id, $report->reviewed_by_admin_id);
        $this->assertNotNull($report->reviewed_at);
    }

    public function test_user_level_report_renders_reported_user_name(): void
    {
        $admin = $this->admin(['chats.manage']);
        $reporter = User::factory()->create(['name' => 'Reporter Two']);
        $reported = User::factory()->create(['name' => 'Bad Actor User']);
        ChatMessageReport::create([
            'reporter_user_id' => $reporter->id,
            'reported_user_id' => $reported->id,
            'reason' => 'harassment',
            'status' => ChatMessageReport::STATUS_PENDING,
        ]);

        Livewire::actingAs($admin, 'admin')
            ->test(ChatReportQueue::class)
            ->assertSee('Bad Actor User');
    }
}
