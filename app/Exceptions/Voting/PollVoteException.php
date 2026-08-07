<?php

namespace App\Exceptions\Voting;

use RuntimeException;

/**
 * A rejected vote. Each factory carries its own machine-readable error code and
 * HTTP status, so the API can tell the client WHY a vote was refused.
 *
 * This used to be a single opaque `VOTE_REJECTED` 422 for three different
 * causes, which the client could only render as one generic message. That made
 * the app tell a member "your vote was not recorded" when the real cause was
 * ALREADY_VOTED — i.e. their vote *was* recorded (cast on another device, or a
 * submit that timed out but actually landed) — and then immediately render the
 * counted vote. On a members' ballot that is the worst possible wrong message.
 *
 * The status codes are load-bearing for already-shipped app builds, which
 * branch on HTTP status only (never on `error.code`): ineligible stays 403,
 * every other rejection stays 422. Shipped builds also display `getMessage()`
 * verbatim, so the message strings are deliberately left unchanged.
 */
class PollVoteException extends RuntimeException
{
    /** Poll is draft, closed, or outside its [opens_at, closes_at) window. */
    public const CODE_NOT_OPEN = 'POLL_NOT_OPEN';

    /** Member has already voted and the poll does not allow re-voting. */
    public const CODE_ALREADY_VOTED = 'ALREADY_VOTED';

    /** Empty selection, unknown option id, or more options than max_selections. */
    public const CODE_BAD_SELECTION = 'BAD_SELECTION';

    /** Poll's audience filters exclude this member. Already distinct (403). */
    public const CODE_INELIGIBLE = 'FORBIDDEN';

    private function __construct(
        string $message,
        public readonly string $errorCode,
        public readonly int $httpStatus,
    ) {
        parent::__construct($message);
    }

    public static function notOpen(): self
    {
        return new self(
            'This poll is not open for voting.',
            self::CODE_NOT_OPEN,
            422,
        );
    }

    public static function ineligible(): self
    {
        return new self(
            'You are not eligible to vote in this poll.',
            self::CODE_INELIGIBLE,
            403,
        );
    }

    public static function alreadyVoted(): self
    {
        return new self(
            'You have already voted and changes are not allowed.',
            self::CODE_ALREADY_VOTED,
            422,
        );
    }

    public static function badSelection(): self
    {
        return new self(
            'Invalid number of selections for this poll.',
            self::CODE_BAD_SELECTION,
            422,
        );
    }
}
