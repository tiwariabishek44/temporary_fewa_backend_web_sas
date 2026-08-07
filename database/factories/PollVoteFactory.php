<?php

namespace Database\Factories;

use App\Models\Member;
use App\Models\Poll;
use App\Models\PollOption;
use App\Models\PollVote;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PollVote>
 */
class PollVoteFactory extends Factory
{
    protected $model = PollVote::class;

    public function definition(): array
    {
        $poll = Poll::factory();

        return [
            'poll_id' => $poll,
            'member_id' => Member::factory(),
            'poll_option_id' => PollOption::factory(),
        ];
    }
}
