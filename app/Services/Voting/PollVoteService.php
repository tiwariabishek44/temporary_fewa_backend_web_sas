<?php

namespace App\Services\Voting;

use App\Exceptions\Voting\PollVoteException;
use App\Models\Member;
use App\Models\Poll;
use App\Models\PollVote;
use App\Services\Audience\AudienceResolver;
use Illuminate\Support\Facades\DB;

class PollVoteService
{
    public function __construct(private readonly AudienceResolver $audience) {}

    /**
     * Cast (or, when allowed, replace) a member's vote on a poll.
     *
     * @param  array<int,int>  $optionIds
     *
     * @throws PollVoteException
     */
    public function castVote(Poll $poll, Member $member, array $optionIds): void
    {
        if (! $poll->isOpen()) {
            throw PollVoteException::notOpen();
        }

        if (! $this->audience->includes($poll->audience_filters ?? [], (int) $member->user_id)) {
            throw PollVoteException::ineligible();
        }

        $optionIds = array_values(array_unique(array_map('intval', $optionIds)));
        $validIds = $poll->options()->pluck('id')->map(static fn ($id) => (int) $id)->all();

        if ($optionIds === [] || array_diff($optionIds, $validIds) !== []) {
            throw PollVoteException::badSelection();
        }

        if (count($optionIds) > (int) $poll->max_selections) {
            throw PollVoteException::badSelection();
        }

        $alreadyVoted = $poll->hasMemberVoted($member->id);

        if ($alreadyVoted && ! $poll->allow_revote) {
            throw PollVoteException::alreadyVoted();
        }

        DB::transaction(function () use ($poll, $member, $optionIds, $alreadyVoted): void {
            if ($alreadyVoted) {
                $poll->votes()->where('member_id', $member->id)->delete();
            }

            foreach ($optionIds as $optionId) {
                PollVote::create([
                    'poll_id' => $poll->id,
                    'member_id' => $member->id,
                    'poll_option_id' => $optionId,
                ]);
            }
        });
    }
}
