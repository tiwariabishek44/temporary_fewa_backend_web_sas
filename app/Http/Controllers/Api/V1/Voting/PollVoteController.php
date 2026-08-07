<?php

namespace App\Http\Controllers\Api\V1\Voting;

use App\Exceptions\Voting\PollVoteException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Voting\CastVoteRequest;
use App\Models\Poll;
use App\Services\Voting\PollVoteService;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;

class PollVoteController extends Controller
{
    public function __construct(
        private readonly PollVoteService $service,
        private readonly PollController $polls,
    ) {}

    public function store(CastVoteRequest $request, Poll $poll): JsonResponse
    {
        $user = auth('sanctum')->user();
        $member = $user?->member;

        if (! $member) {
            return ApiResponse::error('FORBIDDEN', 'Member account required.', [], 403);
        }

        try {
            $this->service->castVote($poll, $member, $request->input('option_ids', []));
        } catch (PollVoteException $e) {
            // Each rejection carries its own code + status (POLL_NOT_OPEN /
            // ALREADY_VOTED / BAD_SELECTION / FORBIDDEN) so the client can tell
            // the member what actually happened. Previously all three 422 causes
            // collapsed into one opaque VOTE_REJECTED, and the status was
            // recovered by substring-matching the English message for "eligible"
            // — which silently mis-routes the moment a message is reworded or
            // translated.
            return ApiResponse::error($e->errorCode, $e->getMessage(), [], $e->httpStatus);
        }

        // Return the same shape as show() with results now revealed.
        return ApiResponse::success($this->polls->detailPayload($poll->fresh('options'), $member));
    }
}
