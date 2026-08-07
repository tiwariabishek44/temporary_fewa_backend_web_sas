<?php

namespace Tests\Feature\Api\V1\Voting;

use App\Models\AppSetting;
use App\Models\Member;
use App\Models\Poll;
use App\Models\PollOption;
use App\Models\User;
use App\Support\Settings\Settings;
use Laravel\Sanctum\Sanctum;
use Stancl\Tenancy\Middleware\InitializeTenancyByDomainOrSubdomain;
use Stancl\Tenancy\Middleware\PreventAccessFromCentralDomains;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class PollApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutMiddleware([
            PreventAccessFromCentralDomains::class,
            InitializeTenancyByDomainOrSubdomain::class,
        ]);

        AppSetting::query()->updateOrCreate(
            ['key' => 'modules.voting'],
            ['value_bool' => true]
        );

        // The module gate reads Settings via a process cache warmed during app
        // boot; without flushing, the freshly-written AppSetting is invisible
        // and every gated endpoint 403s ("module is not installed").
        Settings::flushCache();
    }

    private function actingMember(): Member
    {
        $user = User::factory()->create(['is_member' => true, 'is_active' => true]);
        $member = Member::factory()->create(['user_id' => $user->id, 'is_active' => true]);
        Sanctum::actingAs($user);

        return $member;
    }

    private function publishedBroadcastPoll(array $attrs = [], int $options = 2): Poll
    {
        $poll = Poll::factory()->create(array_merge([
            'status' => Poll::STATUS_PUBLISHED,
            'audience_filters' => ['broadcast' => true],
        ], $attrs));
        PollOption::factory()->count($options)->create(['poll_id' => $poll->id]);

        return $poll->fresh('options');
    }

    public function test_unauthenticated_user_gets_401(): void
    {
        $this->getJson('/api/v1/polls')->assertUnauthorized();
    }

    public function test_index_lists_published_polls_with_cursor_meta(): void
    {
        $this->actingMember();
        $this->publishedBroadcastPoll();

        $this->getJson('/api/v1/polls')
            ->assertOk()
            ->assertJsonStructure([
                'data' => ['items'],
                'meta' => ['cursors' => ['next', 'prev']],
            ])
            ->assertJsonCount(1, 'data.items')
            ->assertJsonPath('data.items.0.has_voted', false)
            ->assertJsonPath('data.items.0.results_visible', false)
            ->assertJsonPath('data.items.0.total_votes', null);
    }

    public function test_index_excludes_polls_whose_audience_excludes_member(): void
    {
        $this->actingMember();
        // Audience restricted to a user that is not the acting member.
        $this->publishedBroadcastPoll(['audience_filters' => ['user_ids' => [-1]]]);

        $this->getJson('/api/v1/polls')
            ->assertOk()
            ->assertJsonCount(0, 'data.items');
    }

    public function test_index_excludes_draft_polls(): void
    {
        $this->actingMember();
        $this->publishedBroadcastPoll(['status' => Poll::STATUS_DRAFT]);

        $this->getJson('/api/v1/polls')
            ->assertOk()
            ->assertJsonCount(0, 'data.items');
    }

    public function test_index_includes_closed_polls_with_results_visible(): void
    {
        $member = $this->actingMember();
        $this->publishedBroadcastPoll(['status' => Poll::STATUS_CLOSED]);

        $this->getJson('/api/v1/polls')
            ->assertOk()
            ->assertJsonCount(1, 'data.items')
            ->assertJsonPath('data.items.0.results_visible', true)
            ->assertJsonPath('data.items.0.total_votes', 0);
    }

    public function test_show_hides_results_until_member_votes(): void
    {
        $this->actingMember();
        $poll = $this->publishedBroadcastPoll();

        $res = $this->getJson("/api/v1/polls/{$poll->id}")->assertOk();

        $res->assertJsonPath('data.results_visible', false)
            ->assertJsonPath('data.has_voted', false)
            ->assertJsonPath('data.is_eligible', true)
            ->assertJsonPath('data.total_votes', null)
            ->assertJsonPath('data.poll.is_open', true)
            ->assertJsonPath('data.my_selection', []);

        $this->assertNull($res->json('data.options.0.votes_count'));
    }

    public function test_show_returns_403_when_audience_excludes_member(): void
    {
        $this->actingMember();
        $poll = $this->publishedBroadcastPoll(['audience_filters' => ['user_ids' => [-1]]]);

        $this->getJson("/api/v1/polls/{$poll->id}")
            ->assertForbidden();
    }

    public function test_show_reveals_results_when_poll_closed(): void
    {
        $this->actingMember();
        $poll = $this->publishedBroadcastPoll(['status' => Poll::STATUS_CLOSED]);

        $this->getJson("/api/v1/polls/{$poll->id}")
            ->assertOk()
            ->assertJsonPath('data.results_visible', true)
            ->assertJsonPath('data.total_votes', 0)
            ->assertJsonPath('data.options.0.votes_count', 0);
    }

    public function test_member_can_vote_and_then_sees_results(): void
    {
        $this->actingMember();
        $poll = $this->publishedBroadcastPoll();
        $opts = $poll->options;

        $this->postJson("/api/v1/polls/{$poll->id}/vote", ['option_ids' => [$opts[0]->id]])
            ->assertOk()
            ->assertJsonPath('data.results_visible', true)
            ->assertJsonPath('data.has_voted', true)
            ->assertJsonPath('data.my_selection.0', $opts[0]->id)
            ->assertJsonPath('data.options.0.votes_count', 1)
            ->assertJsonPath('data.total_votes', 1);
    }

    public function test_ineligible_member_cannot_vote(): void
    {
        $this->actingMember();
        $poll = $this->publishedBroadcastPoll(['audience_filters' => ['user_ids' => [-1]]]);
        $opts = $poll->options;

        $this->postJson("/api/v1/polls/{$poll->id}/vote", ['option_ids' => [$opts[0]->id]])
            ->assertStatus(403);
    }

    public function test_cannot_vote_on_closed_poll(): void
    {
        $this->actingMember();
        $poll = $this->publishedBroadcastPoll(['status' => Poll::STATUS_CLOSED]);
        $opts = $poll->options;

        $this->postJson("/api/v1/polls/{$poll->id}/vote", ['option_ids' => [$opts[0]->id]])
            ->assertStatus(422);
    }

    public function test_vote_requires_option_ids(): void
    {
        $this->actingMember();
        $poll = $this->publishedBroadcastPoll();

        $this->postJson("/api/v1/polls/{$poll->id}/vote", ['option_ids' => []])
            ->assertStatus(422);
    }

    public function test_revote_replaces_selection_when_allowed(): void
    {
        $this->actingMember();
        $poll = $this->publishedBroadcastPoll(['allow_revote' => true]);
        $opts = $poll->options;

        $this->postJson("/api/v1/polls/{$poll->id}/vote", ['option_ids' => [$opts[0]->id]])
            ->assertOk();

        $this->postJson("/api/v1/polls/{$poll->id}/vote", ['option_ids' => [$opts[1]->id]])
            ->assertOk()
            ->assertJsonPath('data.my_selection.0', $opts[1]->id)
            ->assertJsonPath('data.options.0.votes_count', 0)
            ->assertJsonPath('data.options.1.votes_count', 1)
            ->assertJsonPath('data.total_votes', 1);
    }

    public function test_revote_rejected_when_not_allowed(): void
    {
        $this->actingMember();
        $poll = $this->publishedBroadcastPoll(['allow_revote' => false]);
        $opts = $poll->options;

        $this->postJson("/api/v1/polls/{$poll->id}/vote", ['option_ids' => [$opts[0]->id]])
            ->assertOk();

        $this->postJson("/api/v1/polls/{$poll->id}/vote", ['option_ids' => [$opts[1]->id]])
            ->assertStatus(422);
    }

    // --- is_open on the list resource -------------------------------------
    // Without this, clients had to recompute openness from opens_at/closes_at
    // against the DEVICE clock; a member with a skewed clock saw "no open
    // polls" and could not vote at all.

    public function test_index_exposes_is_open_on_each_item(): void
    {
        $this->actingMember();
        $this->publishedBroadcastPoll(['opens_at' => now()->subHour(), 'closes_at' => now()->addHour()]);

        $this->getJson('/api/v1/polls')
            ->assertOk()
            ->assertJsonPath('data.items.0.is_open', true);
    }

    public function test_index_is_open_is_false_for_a_published_poll_past_its_close_time(): void
    {
        $this->actingMember();

        // status is still `published` — the close sweeper has not run yet. The
        // list must NOT report this as open just because its status says so.
        $this->publishedBroadcastPoll(['opens_at' => now()->subDay(), 'closes_at' => now()->subMinute()]);

        $this->getJson('/api/v1/polls')
            ->assertOk()
            ->assertJsonPath('data.items.0.status', Poll::STATUS_PUBLISHED)
            ->assertJsonPath('data.items.0.is_open', false);
    }

    public function test_index_is_open_is_false_for_a_closed_poll(): void
    {
        $this->actingMember();
        $this->publishedBroadcastPoll(['status' => Poll::STATUS_CLOSED]);

        $this->getJson('/api/v1/polls')
            ->assertOk()
            ->assertJsonPath('data.items.0.is_open', false);
    }

    // --- ?open=1 filter ----------------------------------------------------

    public function test_index_open_filter_returns_only_open_polls(): void
    {
        $this->actingMember();

        $open = $this->publishedBroadcastPoll(['opens_at' => now()->subHour(), 'closes_at' => now()->addHour()]);
        $this->publishedBroadcastPoll(['status' => Poll::STATUS_CLOSED]);                                  // closed
        $this->publishedBroadcastPoll(['opens_at' => now()->addHour()]);                                   // not yet open
        $this->publishedBroadcastPoll(['opens_at' => now()->subDay(), 'closes_at' => now()->subMinute()]); // past close, unswept

        $res = $this->getJson('/api/v1/polls?open=1')->assertOk();

        $res->assertJsonCount(1, 'data.items')
            ->assertJsonPath('data.items.0.id', $open->id)
            ->assertJsonPath('data.items.0.is_open', true);
    }

    public function test_index_without_open_param_is_unchanged(): void
    {
        $this->actingMember();

        $this->publishedBroadcastPoll(['opens_at' => now()->subHour(), 'closes_at' => now()->addHour()]);
        $this->publishedBroadcastPoll(['status' => Poll::STATUS_CLOSED]);
        $this->publishedBroadcastPoll(['opens_at' => now()->addHour()]);

        // Back-compat: shipped builds send no `open` param and must still see
        // every published + closed poll. `open=0` is likewise a no-op.
        $this->getJson('/api/v1/polls')->assertOk()->assertJsonCount(3, 'data.items');
        $this->getJson('/api/v1/polls?open=0')->assertOk()->assertJsonCount(3, 'data.items');
    }

    public function test_index_open_filter_excludes_drafts(): void
    {
        $this->actingMember();
        $this->publishedBroadcastPoll(['status' => Poll::STATUS_DRAFT]);

        $this->getJson('/api/v1/polls?open=1')
            ->assertOk()
            ->assertJsonCount(0, 'data.items');
    }

    public function test_index_open_filter_still_applies_audience_rules(): void
    {
        $this->actingMember();

        // Open on the clock, but the audience excludes this member. ?open=1
        // must not become a way around the audience gate.
        $this->publishedBroadcastPoll([
            'audience_filters' => ['user_ids' => [-1]],
            'opens_at' => now()->subHour(),
            'closes_at' => now()->addHour(),
        ]);

        $this->getJson('/api/v1/polls?open=1')
            ->assertOk()
            ->assertJsonCount(0, 'data.items');
    }

    // --- distinct vote-rejection codes -------------------------------------
    // One opaque VOTE_REJECTED for three causes forced the app to guess, and it
    // guessed "poll closed, vote not recorded" even when the member HAD voted.

    public function test_vote_on_closed_poll_returns_poll_not_open_code(): void
    {
        $this->actingMember();
        $poll = $this->publishedBroadcastPoll(['status' => Poll::STATUS_CLOSED]);

        $this->postJson("/api/v1/polls/{$poll->id}/vote", ['option_ids' => [$poll->options[0]->id]])
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'POLL_NOT_OPEN');
    }

    public function test_vote_outside_the_window_returns_poll_not_open_code(): void
    {
        $this->actingMember();

        // status=published but past closes_at (sweeper has not run).
        $poll = $this->publishedBroadcastPoll(['opens_at' => now()->subDay(), 'closes_at' => now()->subMinute()]);

        $this->postJson("/api/v1/polls/{$poll->id}/vote", ['option_ids' => [$poll->options[0]->id]])
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'POLL_NOT_OPEN');
    }

    public function test_second_vote_returns_already_voted_code_not_poll_not_open(): void
    {
        $this->actingMember();
        $poll = $this->publishedBroadcastPoll(['allow_revote' => false]);
        $opts = $poll->options;

        $this->postJson("/api/v1/polls/{$poll->id}/vote", ['option_ids' => [$opts[0]->id]])
            ->assertOk();

        // THE dangerous case. The member's vote IS recorded. If this reports
        // POLL_NOT_OPEN (or an opaque VOTE_REJECTED the client renders as
        // "the poll closed, your vote was not recorded"), the app tells them
        // their ballot was lost and then renders it counted.
        $this->postJson("/api/v1/polls/{$poll->id}/vote", ['option_ids' => [$opts[1]->id]])
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'ALREADY_VOTED');
    }

    public function test_unknown_option_id_returns_bad_selection_code(): void
    {
        $this->actingMember();
        $poll = $this->publishedBroadcastPoll();

        $this->postJson("/api/v1/polls/{$poll->id}/vote", ['option_ids' => [999999]])
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'BAD_SELECTION');
    }

    public function test_too_many_selections_returns_bad_selection_code(): void
    {
        $this->actingMember();
        $poll = $this->publishedBroadcastPoll(['max_selections' => 1]);
        $opts = $poll->options;

        $this->postJson("/api/v1/polls/{$poll->id}/vote", ['option_ids' => [$opts[0]->id, $opts[1]->id]])
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'BAD_SELECTION');
    }

    public function test_ineligible_member_still_gets_403_forbidden(): void
    {
        $this->actingMember();
        $poll = $this->publishedBroadcastPoll(['audience_filters' => ['user_ids' => [-1]]]);

        // Back-compat: shipped builds branch on HTTP 403 to show the
        // "not eligible" state. Status and code must both be preserved.
        $this->postJson("/api/v1/polls/{$poll->id}/vote", ['option_ids' => [$poll->options[0]->id]])
            ->assertStatus(403)
            ->assertJsonPath('error.code', 'FORBIDDEN');
    }
}
