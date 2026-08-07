<?php

namespace Tests\Feature\Voting;

use App\Livewire\Admin\Voting\PollResults;
use App\Models\AdminUser;
use App\Models\Member;
use App\Models\Permission;
use App\Models\Poll;
use App\Models\PollOption;
use App\Models\PollVote;
use App\Models\User;
use Livewire\Livewire;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class PollResultsTest extends TestCase
{
    use RefreshDatabase;

    private function grant(AdminUser $admin, string $ability): void
    {
        $perm = Permission::query()->firstOrCreate(
            ['name' => $ability],
            ['display_name' => $ability, 'group' => 'voting'],
        );
        $admin->permissions()->syncWithoutDetaching([$perm->id]);
    }

    private function memberNamed(string $name): Member
    {
        $user = User::factory()->create(['name' => $name, 'is_active' => true, 'is_member' => true, 'is_admin' => false]);

        return Member::factory()->create(['user_id' => $user->id, 'is_active' => true]);
    }

    public function test_admin_without_view_results_permission_is_forbidden(): void
    {
        $admin = AdminUser::factory()->create(['is_active' => true]);
        $poll = Poll::factory()->published()->create();

        Livewire::actingAs($admin, 'admin')
            ->test(PollResults::class, ['poll' => $poll->id])
            ->assertForbidden();
    }

    public function test_results_show_counts_percentages_and_total_without_member_identity(): void
    {
        $admin = AdminUser::factory()->create(['is_active' => true]);
        $this->grant($admin, 'voting.view_results');

        $poll = Poll::factory()->published()->create([
            'title' => 'Pick a colour',
            'audience_filters' => ['broadcast' => true],
        ]);
        $optA = PollOption::factory()->create(['poll_id' => $poll->id, 'label' => 'Navy', 'sort_order' => 0]);
        $optB = PollOption::factory()->create(['poll_id' => $poll->id, 'label' => 'Teal', 'sort_order' => 1]);

        // 3 distinct voters: Navy x2, Teal x1. Members deliberately have
        // recognisable names so we can assert they NEVER leak into the view.
        $alice = $this->memberNamed('Alice Secret');
        $bob = $this->memberNamed('Bob Secret');
        $carol = $this->memberNamed('Carol Secret');

        PollVote::query()->create(['poll_id' => $poll->id, 'member_id' => $alice->id, 'poll_option_id' => $optA->id]);
        PollVote::query()->create(['poll_id' => $poll->id, 'member_id' => $bob->id, 'poll_option_id' => $optA->id]);
        PollVote::query()->create(['poll_id' => $poll->id, 'member_id' => $carol->id, 'poll_option_id' => $optB->id]);

        Livewire::actingAs($admin, 'admin')
            ->test(PollResults::class, ['poll' => $poll->id])
            ->assertOk()
            ->assertSee('Navy')
            ->assertSee('Teal')
            ->assertSee('Pick a colour')
            // Aggregate counts visible.
            ->assertSeeInOrder(['Navy', '2'])
            // Anonymity guarantee: no member name anywhere.
            ->assertDontSee('Alice Secret')
            ->assertDontSee('Bob Secret')
            ->assertDontSee('Carol Secret');
    }

    public function test_results_handle_a_poll_with_no_votes(): void
    {
        $admin = AdminUser::factory()->create(['is_active' => true]);
        $this->grant($admin, 'voting.view_results');

        $poll = Poll::factory()->published()->create(['audience_filters' => ['broadcast' => true]]);
        PollOption::factory()->count(2)->create(['poll_id' => $poll->id]);

        Livewire::actingAs($admin, 'admin')
            ->test(PollResults::class, ['poll' => $poll->id])
            ->assertOk()
            ->assertViewHas('totalVotes', 0);
    }
}
