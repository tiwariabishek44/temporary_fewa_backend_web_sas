<?php

namespace App\Services\Voting;

use App\Models\Poll;

/**
 * Closes published polls whose scheduled close time has passed. Extracted from
 * the command so the rule is unit-testable inside a single tenant context
 * (mirrors how the loans command delegates to LoanStatusReconciler).
 */
class PollCloser
{
    /**
     * Close every published poll past its closes_at. Returns the count closed.
     */
    public function closeDue(): int
    {
        $now = now();

        $duePolls = Poll::query()
            ->where('status', Poll::STATUS_PUBLISHED)
            ->whereNotNull('closes_at')
            ->where('closes_at', '<=', $now)
            ->get();

        foreach ($duePolls as $poll) {
            $poll->update([
                'status' => Poll::STATUS_CLOSED,
                'closed_at' => $now,
            ]);
        }

        return $duePolls->count();
    }
}
