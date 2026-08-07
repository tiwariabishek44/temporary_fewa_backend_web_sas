<?php

namespace App\Support\Membership;

use App\Support\Calendar\RenewalAnchor;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * Pure, DB-free re-anchor rule for the one-shot "end-of-Ashadh" term backfill.
 *
 * Business rule ("never shorten, round up"): a member's new term_end is the FIRST
 * Ashadh (BS month 3) month-end that falls ON OR AFTER their current term_end.
 * Nobody loses paid-for time; a term already sitting on an Ashadh-end is unchanged,
 * which makes the backfill idempotent (a re-run resolves each new end to itself).
 *
 * The anchor is built EXPLICITLY as ashadh_end (never read from tenant settings) so
 * the backfill is correct even before the tenant flips renewal.anchor_policy, and is
 * fully deterministic regardless of configuration.
 */
class AshadhTermReanchor
{
    /** The fixed ashadh_end anchor, built explicitly — never from settings. */
    public static function anchor(): RenewalAnchor
    {
        return RenewalAnchor::coerce(RenewalAnchor::POLICY_ASHADH_END, null, null);
    }

    /**
     * First Ashadh (BS month 3) month-end on or after $termEnd.
     *
     * RenewalAnchor::resolveNextAnchor() returns the next Ashadh-end STRICTLY AFTER
     * its argument. Feeding it (term_end − 1 day) converts "strictly after" into
     * "on or after term_end":
     *   - if term_end already is an Ashadh-end, the strictly-after result of
     *     (term_end − 1 day) is term_end itself  → unchanged (idempotent);
     *   - otherwise it is the next Ashadh-end ≥ term_end (a small forward extension).
     *
     * Ashadh is 31 or 32 days depending on the BS year; resolveNextAnchor recomputes
     * the true month-end per year, so the result always lands on the real last day.
     */
    public static function firstAshadhEndOnOrAfter(CarbonInterface $termEnd): CarbonImmutable
    {
        $dayBefore = CarbonImmutable::parse($termEnd->toDateString())->startOfDay()->subDay();

        return static::anchor()->resolveNextAnchor($dayBefore);
    }

    /** Boundary tolerance: a natural end within this many days PAST a masanta snaps back to it. */
    public const BOUNDARY_TOLERANCE_DAYS = 35;

    /**
     * Align $date to an Ashadh (BS month 3) masanta, ROUNDING UP by default and only
     * snapping BACK when $date sits within $toleranceDays PAST the masanta just behind it.
     *
     * This is the fix for the "doubled term" footgun WITHOUT breaking never-shorten. A
     * member's natural end is term_start + period − 1 day; for someone who joined a few
     * days after Ashadh ended, that lands a FEW DAYS PAST the next masanta, and an
     * unconditional round-up would jump a WHOLE fiscal year forward (~2× the term).
     * Rounding up is the correct, never-shorten behaviour for any OTHER (mid-cycle) end.
     *
     * So the rule is: default ROUND UP (never shorten a mid-cycle term); apply a small
     * snap-back ONLY within $toleranceDays of the masanta immediately behind $date, which
     * is exactly the over-extension the round-up bug created. A term ending well inside a
     * cycle (beyond the tolerance) is rounded UP to the next fiscal line, never shortened.
     * Contrast the previous unconditional-nearest behaviour, which could snap a legit
     * mid-cycle end backward by up to ~half a year.
     *
     *   - upper = firstAshadhEndOnOrAfter($date): masanta on/after $date. If it equals
     *     $date, $date already sits on a masanta → return it.
     *   - lower = the masanta immediately BEFORE upper (resolve the next anchor strictly
     *     after upper − 370 days; 370 is greater than the longest BS year (366) yet less
     *     than two of the shortest, so it lands exactly one cycle earlier — deterministic).
     *   - daysPastLower = whole days from lower to $date. ≤ tolerance → return lower (snap
     *     back, undo the doubling); otherwise → return upper (round up, never shorten).
     *
     * Pure / DB-free / deterministic, like the rest of this class. The correct end is
     * always computed from term_start via this helper — never re-derived from a
     * (possibly already over-extended) stored term_end.
     */
    public static function alignToAshadh(CarbonInterface $date, int $toleranceDays = self::BOUNDARY_TOLERANCE_DAYS): CarbonImmutable
    {
        $target = CarbonImmutable::parse($date->toDateString())->startOfDay();

        $upper = static::firstAshadhEndOnOrAfter($target);

        if ($upper->toDateString() === $target->toDateString()) {
            return $upper;
        }

        // The masanta one cycle before upper. resolveNextAnchor() returns the next
        // Ashadh-end STRICTLY AFTER its argument; feeding it (upper − 370 days) — a
        // point that necessarily sits between the previous two masantas — yields the
        // masanta immediately before upper.
        $lower = static::anchor()->resolveNextAnchor($upper->subDays(370));

        // Whole days from the masanta just behind $date to $date, computed at midnight
        // UTC so the distance is an exact integer independent of any timezone the
        // calendar round-trip may carry.
        $targetTs = CarbonImmutable::parse($target->toDateString(), 'UTC')->getTimestamp();
        $lowerTs = CarbonImmutable::parse($lower->toDateString(), 'UTC')->getTimestamp();
        $daysPastLower = intdiv($targetTs - $lowerTs, 86400);

        return $daysPastLower <= $toleranceDays ? $lower : $upper;
    }
}
