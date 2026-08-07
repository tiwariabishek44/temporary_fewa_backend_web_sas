<?php

namespace Tests\Feature\Voting;

use App\Livewire\Admin\Voting\PollList;
use App\Models\AdminUser;
use App\Models\Member;
use App\Models\Notification;
use App\Models\Permission;
use App\Models\Poll;
use App\Models\PollOption;
use App\Models\User;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class PollListTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
    }

    private function activeMember(): Member
    {
        $user = User::factory()->create(['is_active' => true, 'is_member' => true, 'is_admin' => false]);

        return Member::factory()->create(['user_id' => $user->id, 'is_active' => true]);
    }

    private function grant(AdminUser $admin, string $ability): void
    {
        $perm = Permission::query()->firstOrCreate(
            ['name' => $ability],
            ['display_name' => $ability, 'group' => 'voting'],
        );
        $admin->permissions()->syncWithoutDetaching([$perm->id]);
    }

    public function test_admin_without_view_permission_cannot_open_the_list(): void
    {
        $admin = AdminUser::factory()->create(['is_active' => true]);

        Livewire::actingAs($admin, 'admin')
            ->test(PollList::class)
            ->assertForbidden();
    }

    public function test_list_shows_poll_title_and_status(): void
    {
        $admin = AdminUser::factory()->create(['is_active' => true]);
        $this->grant($admin, 'voting.view');

        $poll = Poll::factory()->published()->create(['title' => 'Annual Venue Vote']);
        PollOption::factory()->count(2)->create(['poll_id' => $poll->id]);

        Livewire::actingAs($admin, 'admin')
            ->test(PollList::class)
            ->assertOk()
            ->assertSee('Annual Venue Vote')
            ->assertSee('Published');
    }

    public function test_search_filters_polls_by_title(): void
    {
        $admin = AdminUser::factory()->create(['is_active' => true]);
        $this->grant($admin, 'voting.view');

        Poll::factory()->create(['title' => 'Keep Me Visible']);
        Poll::factory()->create(['title' => 'Hidden Other']);

        Livewire::actingAs($admin, 'admin')
            ->test(PollList::class)
            ->set('search', 'Keep Me')
            ->assertSee('Keep Me Visible')
            ->assertDontSee('Hidden Other');
    }

    public function test_status_filter_narrows_results(): void
    {
        $admin = AdminUser::factory()->create(['is_active' => true]);
        $this->grant($admin, 'voting.view');

        Poll::factory()->draft()->create(['title' => 'Draft Poll AAA']);
        Poll::factory()->closed()->create(['title' => 'Closed Poll BBB']);

        Livewire::actingAs($admin, 'admin')
            ->test(PollList::class)
            ->set('status', Poll::STATUS_DRAFT)
            ->assertSee('Draft Poll AAA')
            ->assertDontSee('Closed Poll BBB');
    }

    public function test_publish_flips_draft_to_published_and_notifies(): void
    {
        $this->activeMember();
        $admin = AdminUser::factory()->create(['is_active' => true]);
        $this->grant($admin, 'voting.view');
        $this->grant($admin, 'voting.publish');

        $poll = Poll::factory()->draft()->create(['audience_filters' => ['broadcast' => true]]);
        PollOption::factory()->count(2)->create(['poll_id' => $poll->id]);

        Livewire::actingAs($admin, 'admin')
            ->test(PollList::class)
            ->call('publish', $poll->id);

        $poll->refresh();
        $this->assertSame(Poll::STATUS_PUBLISHED, $poll->status);
        $this->assertNotNull($poll->published_at);
        $this->assertSame(1, Notification::query()->where('type', 'poll.opened')->count());
    }

    public function test_close_flips_published_to_closed(): void
    {
        $admin = AdminUser::factory()->create(['is_active' => true]);
        $this->grant($admin, 'voting.view');
        $this->grant($admin, 'voting.close');

        $poll = Poll::factory()->published()->create();

        Livewire::actingAs($admin, 'admin')
            ->test(PollList::class)
            ->call('close', $poll->id);

        $poll->refresh();
        $this->assertSame(Poll::STATUS_CLOSED, $poll->status);
        $this->assertNotNull($poll->closed_at);
    }

    public function test_admin_without_publish_permission_cannot_publish(): void
    {
        $admin = AdminUser::factory()->create(['is_active' => true]);
        $this->grant($admin, 'voting.view');

        $poll = Poll::factory()->draft()->create();
        PollOption::factory()->count(2)->create(['poll_id' => $poll->id]);

        Livewire::actingAs($admin, 'admin')
            ->test(PollList::class)
            ->call('publish', $poll->id)
            ->assertForbidden();

        $this->assertSame(Poll::STATUS_DRAFT, $poll->fresh()->status);
    }
}
