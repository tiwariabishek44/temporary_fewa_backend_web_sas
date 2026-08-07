<?php

namespace Tests\Unit\Models;

use App\Models\Member;
use App\Models\Poll;
use App\Models\PollOption;
use App\Models\PollVote;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class PollTest extends TestCase
{
    use RefreshDatabase;

    public function test_is_open_issues_zero_queries_on_a_hydrated_model(): void
    {
        // The list endpoint attaches `is_open` to every already-hydrated poll
        // it maps. That is only free if isOpen() touches no database — it reads
        // status/opens_at/closes_at off the loaded attributes and nothing else.
        // This is the proof of the "zero extra queries / no N+1" requirement.
        $poll = Poll::factory()->create([
            'status' => Poll::STATUS_PUBLISHED,
            'opens_at' => now()->subHour(),
            'closes_at' => now()->addHour(),
        ])->fresh();

        DB::enableQueryLog();
        DB::flushQueryLog();

        $poll->isOpen();

        $this->assertCount(0, DB::getQueryLog(), 'isOpen() must not query the database.');

        DB::disableQueryLog();
    }

    public function test_is_open_requires_published_status_and_open_window(): void
    {
        $poll = new Poll(['status' => 'draft']);
        $this->assertFalse($poll->isOpen());

        $poll = new Poll(['status' => 'published', 'opens_at' => null, 'closes_at' => null]);
        $this->assertTrue($poll->isOpen());

        $poll = new Poll(['status' => 'published', 'opens_at' => now()->addDay()]);
        $this->assertFalse($poll->isOpen(), 'not open until opens_at');

        $poll = new Poll(['status' => 'published', 'closes_at' => now()->subMinute()]);
        $this->assertFalse($poll->isOpen(), 'closed after closes_at');

        $poll = new Poll(['status' => 'closed']);
        $this->assertFalse($poll->isOpen());
    }

    public function test_audience_filters_casts_to_array(): void
    {
        $poll = new Poll(['audience_filters' => ['broadcast' => true]]);
        $this->assertSame(['broadcast' => true], $poll->audience_filters);
    }

    public function test_options_are_ordered_by_sort_order(): void
    {
        $poll = Poll::factory()->create();
        $b = PollOption::factory()->create(['poll_id' => $poll->id, 'sort_order' => 2, 'label' => 'B']);
        $a = PollOption::factory()->create(['poll_id' => $poll->id, 'sort_order' => 1, 'label' => 'A']);

        $labels = $poll->options()->pluck('label')->all();
        $this->assertSame(['A', 'B'], $labels);
    }

    public function test_has_member_voted_and_tally_and_total_votes(): void
    {
        $poll = Poll::factory()->create();
        [$o1, $o2] = PollOption::factory()->count(2)->create(['poll_id' => $poll->id])->all();

        $user = User::factory()->create();
        $member = Member::factory()->create(['user_id' => $user->id]);

        $this->assertFalse($poll->hasMemberVoted($member->id));

        PollVote::factory()->create(['poll_id' => $poll->id, 'member_id' => $member->id, 'poll_option_id' => $o1->id]);

        $this->assertTrue($poll->fresh()->hasMemberVoted($member->id));
        $this->assertSame([$o1->id => 1], $poll->fresh()->tally());
        $this->assertSame(1, $poll->fresh()->totalVotes());
    }
}
