<?php

namespace Tests\Feature\Voting;

use App\Livewire\Admin\Voting\PollForm;
use App\Models\AdminUser;
use App\Models\Member;
use App\Models\Notification;
use App\Models\Permission;
use App\Models\Poll;
use App\Models\PollOption;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class PollFormTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
    }

    private function admin(string ...$abilities): AdminUser
    {
        $admin = AdminUser::factory()->create(['is_active' => true]);
        foreach ($abilities as $ability) {
            $perm = Permission::query()->firstOrCreate(
                ['name' => $ability],
                ['display_name' => $ability, 'group' => 'voting'],
            );
            $admin->permissions()->syncWithoutDetaching([$perm->id]);
        }

        return $admin;
    }

    private function activeMember(): Member
    {
        $user = User::factory()->create(['is_active' => true, 'is_member' => true, 'is_admin' => false]);

        return Member::factory()->create(['user_id' => $user->id, 'is_active' => true]);
    }

    public function test_admin_without_create_permission_cannot_open_the_form(): void
    {
        $admin = AdminUser::factory()->create(['is_active' => true]);

        Livewire::actingAs($admin, 'admin')
            ->test(PollForm::class)
            ->assertForbidden();
    }

    public function test_save_draft_persists_title_and_options(): void
    {
        $admin = $this->admin('voting.create');

        Livewire::actingAs($admin, 'admin')
            ->test(PollForm::class)
            ->set('title', 'Best meeting day?')
            ->set('description', 'Pick a weekday.')
            ->set('options.0.label', 'Monday')
            ->set('options.1.label', 'Friday')
            ->call('saveDraft')
            ->assertHasNoErrors();

        $poll = Poll::query()->where('title', 'Best meeting day?')->firstOrFail();
        $this->assertSame(Poll::STATUS_DRAFT, $poll->status);
        $this->assertNull($poll->published_at);
        $this->assertSame(['Monday', 'Friday'], $poll->options->pluck('label')->all());
        $this->assertSame($admin->id, $poll->created_by_admin_user_id);
    }

    public function test_save_draft_requires_at_least_two_options(): void
    {
        $admin = $this->admin('voting.create');

        Livewire::actingAs($admin, 'admin')
            ->test(PollForm::class)
            ->set('title', 'Lonely option')
            ->set('options.0.label', 'Only one')
            ->set('options.1.label', '')
            ->call('saveDraft')
            ->assertHasErrors(['options']);

        $this->assertSame(0, Poll::query()->count());
    }

    public function test_publish_sets_status_and_dispatches_poll_opened_notification(): void
    {
        $this->activeMember();
        $admin = $this->admin('voting.create', 'voting.publish');

        Livewire::actingAs($admin, 'admin')
            ->test(PollForm::class)
            ->set('title', 'Approve the new logo?')
            ->set('options.0.label', 'Yes')
            ->set('options.1.label', 'No')
            ->call('publish')
            ->assertHasNoErrors();

        $poll = Poll::query()->where('title', 'Approve the new logo?')->firstOrFail();
        $this->assertSame(Poll::STATUS_PUBLISHED, $poll->status);
        $this->assertNotNull($poll->published_at);

        $notification = Notification::query()->where('type', 'poll.opened')->first();
        $this->assertNotNull($notification, 'Publishing must dispatch a poll.opened notification.');
        $this->assertSame((string) $poll->id, $notification->data['poll_id'] ?? null);
        $this->assertSame('/voting/'.$poll->id, $notification->link);
    }

    public function test_datetime_local_is_parsed_in_kathmandu_and_stored_as_utc(): void
    {
        Carbon::setTestNow('2026-06-10 00:00:00');
        $admin = $this->admin('voting.create');

        Livewire::actingAs($admin, 'admin')
            ->test(PollForm::class)
            ->set('title', 'Scheduled poll')
            ->set('options.0.label', 'A')
            ->set('options.1.label', 'B')
            ->set('opensAt', '2026-06-15T10:00')
            ->set('closesAt', '2026-06-20T18:00')
            ->call('saveDraft')
            ->assertHasNoErrors();

        $poll = Poll::query()->where('title', 'Scheduled poll')->firstOrFail();

        // 10:00 Kathmandu (UTC+5:45) == 04:15 UTC.
        $this->assertSame('2026-06-15 04:15:00', $poll->opens_at->utc()->format('Y-m-d H:i:s'));
        $this->assertSame('2026-06-20 12:15:00', $poll->closes_at->utc()->format('Y-m-d H:i:s'));

        Carbon::setTestNow();
    }

    public function test_edit_loads_existing_poll_and_updates_it(): void
    {
        $admin = $this->admin('voting.update');

        $poll = Poll::factory()->draft()->create(['title' => 'Old title', 'max_selections' => 1]);
        PollOption::factory()->create(['poll_id' => $poll->id, 'label' => 'First', 'sort_order' => 0]);
        PollOption::factory()->create(['poll_id' => $poll->id, 'label' => 'Second', 'sort_order' => 1]);

        Livewire::actingAs($admin, 'admin')
            ->test(PollForm::class, ['poll' => $poll->id])
            ->assertSet('title', 'Old title')
            ->set('title', 'New title')
            ->call('saveDraft')
            ->assertHasNoErrors();

        $this->assertSame('New title', $poll->fresh()->title);
        $this->assertSame(['First', 'Second'], $poll->fresh()->options->pluck('label')->all());
    }

    public function test_eligible_count_reflects_audience(): void
    {
        $this->activeMember();
        $this->activeMember();
        $admin = $this->admin('voting.create');

        Livewire::actingAs($admin, 'admin')
            ->test(PollForm::class)
            ->set('broadcastAll', true)
            ->assertSet('eligibleCount', 2);
    }
}
