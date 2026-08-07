<?php

namespace Tests\Unit\Services\Voting;

use App\Exceptions\Voting\PollVoteException;
use App\Models\Member;
use App\Models\Poll;
use App\Models\PollOption;
use App\Models\User;
use App\Services\Voting\PollVoteService;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class PollVoteServiceTest extends TestCase
{
    use RefreshDatabase;

    private function makePoll(array $attrs = [], int $options = 2): Poll
    {
        $poll = Poll::factory()->create(array_merge([
            'status' => 'published',
            'audience_filters' => ['broadcast' => true],
        ], $attrs));

        PollOption::factory()->count($options)->create(['poll_id' => $poll->id]);

        return $poll->fresh('options');
    }

    private function activeMember(): Member
    {
        $user = User::factory()->create(['is_active' => true, 'is_member' => true]);

        return Member::factory()->create(['user_id' => $user->id, 'is_active' => true]);
    }

    public function test_member_can_cast_single_vote(): void
    {
        $poll = $this->makePoll();
        $member = $this->activeMember();
        $option = $poll->options->first();

        app(PollVoteService::class)->castVote($poll, $member, [$option->id]);

        $this->assertSame(1, $poll->votes()->where('member_id', $member->id)->count());
        $this->assertSame([$option->id => 1], $poll->fresh()->tally());
    }

    public function test_revote_replaces_when_allowed(): void
    {
        $poll = $this->makePoll(['allow_revote' => true]);
        $member = $this->activeMember();
        [$a, $b] = [$poll->options[0], $poll->options[1]];

        $svc = app(PollVoteService::class);
        $svc->castVote($poll, $member, [$a->id]);
        $svc->castVote($poll, $member, [$b->id]);

        $this->assertSame([$b->id => 1], $poll->fresh()->tally());
        $this->assertSame(1, $poll->fresh()->votes()->where('member_id', $member->id)->count());
    }

    public function test_revote_rejected_when_not_allowed(): void
    {
        $poll = $this->makePoll(['allow_revote' => false]);
        $member = $this->activeMember();
        $svc = app(PollVoteService::class);
        $svc->castVote($poll, $member, [$poll->options[0]->id]);

        $this->expectException(PollVoteException::class);
        $svc->castVote($poll, $member, [$poll->options[1]->id]);
    }

    public function test_rejects_more_than_max_selections(): void
    {
        $poll = $this->makePoll(['max_selections' => 1]);
        $member = $this->activeMember();
        $this->expectException(PollVoteException::class);
        app(PollVoteService::class)->castVote($poll, $member, $poll->options->pluck('id')->all());
    }

    public function test_allows_multiple_selections_up_to_max(): void
    {
        $poll = $this->makePoll(['max_selections' => 2]);
        $member = $this->activeMember();
        $ids = $poll->options->pluck('id')->all();

        app(PollVoteService::class)->castVote($poll, $member, $ids);

        $this->assertSame(2, $poll->fresh()->votes()->where('member_id', $member->id)->count());
        $this->assertSame(1, $poll->fresh()->totalVotes());
    }

    public function test_rejects_empty_selection(): void
    {
        $poll = $this->makePoll();
        $member = $this->activeMember();
        $this->expectException(PollVoteException::class);
        app(PollVoteService::class)->castVote($poll, $member, []);
    }

    public function test_rejects_option_from_another_poll(): void
    {
        $poll = $this->makePoll();
        $member = $this->activeMember();
        $other = $this->makePoll();

        $this->expectException(PollVoteException::class);
        app(PollVoteService::class)->castVote($poll, $member, [$other->options[0]->id]);
    }

    public function test_rejects_closed_poll(): void
    {
        $poll = $this->makePoll(['status' => 'closed']);
        $member = $this->activeMember();
        $this->expectException(PollVoteException::class);
        app(PollVoteService::class)->castVote($poll, $member, [$poll->options[0]->id]);
    }

    public function test_rejects_draft_poll(): void
    {
        $poll = $this->makePoll(['status' => 'draft']);
        $member = $this->activeMember();
        $this->expectException(PollVoteException::class);
        app(PollVoteService::class)->castVote($poll, $member, [$poll->options[0]->id]);
    }

    public function test_rejects_poll_not_yet_open(): void
    {
        $poll = $this->makePoll(['opens_at' => now()->addDay()]);
        $member = $this->activeMember();
        $this->expectException(PollVoteException::class);
        app(PollVoteService::class)->castVote($poll, $member, [$poll->options[0]->id]);
    }

    public function test_rejects_ineligible_member(): void
    {
        $poll = $this->makePoll(['audience_filters' => ['user_ids' => [-1]]]);
        $member = $this->activeMember();
        $this->expectException(PollVoteException::class);
        app(PollVoteService::class)->castVote($poll, $member, [$poll->options[0]->id]);
    }
}
