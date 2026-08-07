<?php

namespace App\Http\Controllers\Api\V1\Voting;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\Voting\PollOptionResource;
use App\Http\Resources\Api\V1\Voting\PollResource;
use App\Models\Member;
use App\Models\Poll;
use App\Services\Audience\AudienceResolver;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PollController extends Controller
{
    public function __construct(private readonly AudienceResolver $audience) {}

    public function index(Request $request): JsonResponse
    {
        $user = auth('sanctum')->user();
        $member = $user?->member;

        if (! $member) {
            return ApiResponse::paginated(['items' => []]);
        }

        // Clamp the caller-supplied page size to the house range.
        $pageSize = max(5, min((int) $request->integer('page_size', 20), 50));

        // Published + recently-closed polls only. Order by published_at with id
        // as a stable tiebreaker so the cursor is deterministic.
        $query = Poll::query()
            ->whereIn('status', [Poll::STATUS_PUBLISHED, Poll::STATUS_CLOSED]);

        // Optional ?open=1 — narrow to polls currently accepting votes. Pushed
        // into SQL (Poll::scopeOpenNow, the mirror of Poll::isOpen()) rather
        // than filtered in PHP after fetching: a client that only wants open
        // polls must not have to page-walk the whole published_at-ordered
        // history to find them, which silently caps at however many pages it
        // is willing to walk and shows an empty screen when it guesses low.
        // Absent or 0 => unchanged legacy behaviour, so shipped builds that
        // never send the param are unaffected.
        if ($request->boolean('open')) {
            $query->openNow();
        }

        $page = $query
            ->orderByDesc('published_at')
            ->orderByDesc('id')
            ->cursorPaginate($pageSize);

        // Audience filtering is applied post-pagination on the page slice: the
        // audience vocabulary is a User-query, not expressible as a simple
        // WHERE on polls. Eligibility is checked against the member's user_id.
        $items = collect($page->items())
            ->filter(fn (Poll $poll): bool => $this->audience->includes($poll->audience_filters ?? [], (int) $user->id))
            ->map(function (Poll $poll) use ($member): array {
                $hasVoted = $poll->hasMemberVoted($member->id);
                $resultsVisible = $hasVoted || $poll->status === Poll::STATUS_CLOSED;

                return array_merge((new PollResource($poll))->resolve(), [
                    // Server-authoritative open state, same as the detail payload.
                    // Costs ZERO extra queries: isOpen() reads only the already-
                    // hydrated status/opens_at/closes_at attributes. Without it,
                    // clients had to recompute openness from opens_at/closes_at
                    // against the DEVICE clock — so a member with a skewed clock
                    // saw "no open polls" and could not vote at all.
                    'is_open' => $poll->isOpen(),
                    'has_voted' => $hasVoted,
                    'results_visible' => $resultsVisible,
                    'total_votes' => $resultsVisible ? $poll->totalVotes() : null,
                ]);
            })
            ->values()
            ->all();

        return ApiResponse::paginated(['items' => $items], $page);
    }

    public function show(Poll $poll): JsonResponse
    {
        $user = auth('sanctum')->user();
        $member = $user?->member;

        if (! $member || ! $this->audience->includes($poll->audience_filters ?? [], (int) $user->id)) {
            return ApiResponse::error('FORBIDDEN', 'You are not eligible for this poll.', [], 403);
        }

        return ApiResponse::success($this->detailPayload($poll, $member));
    }

    /**
     * Build the poll detail payload shared by show() and the vote endpoint.
     *
     * Results (per-option votes_count + total_votes) are revealed only when the
     * member has voted OR the poll is closed; otherwise those fields are null to
     * preserve the "results after you vote" guarantee. Tallies are anonymous.
     *
     * @return array<string,mixed>
     */
    public function detailPayload(Poll $poll, Member $member): array
    {
        $poll->load('options');

        $hasVoted = $poll->hasMemberVoted($member->id);
        $resultsVisible = $hasVoted || $poll->status === Poll::STATUS_CLOSED;
        $tally = $resultsVisible ? $poll->tally() : [];

        $mySelection = $poll->votes()
            ->where('member_id', $member->id)
            ->pluck('poll_option_id')
            ->map(static fn ($id): int => (int) $id)
            ->all();

        $options = $poll->options->map(function ($option) use ($resultsVisible, $tally): array {
            $arr = (new PollOptionResource($option))->resolve();
            $arr['votes_count'] = $resultsVisible ? (int) ($tally[$option->id] ?? 0) : null;

            return $arr;
        })->all();

        return [
            'poll' => array_merge((new PollResource($poll))->resolve(), [
                'is_open' => $poll->isOpen(),
            ]),
            'options' => $options,
            'is_eligible' => true,
            'my_selection' => $mySelection,
            'has_voted' => $hasVoted,
            'results_visible' => $resultsVisible,
            'total_votes' => $resultsVisible ? $poll->totalVotes() : null,
        ];
    }
}
