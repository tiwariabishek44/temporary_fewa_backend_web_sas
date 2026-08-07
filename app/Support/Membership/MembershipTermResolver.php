<?php

namespace App\Support\Membership;

use App\Support\Calendar\RenewalAnchor;
use App\Support\Settings\Settings;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * Shared term_end / grace_expires_at computation for the two flows that create
 * a member's FIRST membership term:
 *   - the public applicant flow (MembershipOnboardingService::resolveOrCreateTerm)
 *   - the admin manual-add flow (AdminOnboardService::onboard)
 *
 * Both must agree on the same RenewalAnchor-backed policy so a member's term
 * doesn't depend on which door they walked through — the admin no longer
 * types a raw term_end; it's derived here exactly like the applicant path.
 *
 * RenewalService (renewals of an EXISTING term) intentionally keeps its own
 * copy of this math — it is out of scope for this consolidation and was not
 * touched (see docs/implementations for the admin-term-bs-date task).
 */
class MembershipTermResolver
{
    /**
     * Resolve the term_end for a brand-new term starting at $termStart.
     *
     * Lifetime types and zero/negative-period types have no end date.
     * Otherwise, when a fixed renewal anchor is configured (policy != rolling)
     * the end lands on the shared anchor; with the rolling policy it keeps the
     * legacy per-member math (period_months forward, minus a day).
     */
    public static function resolveTermEnd(CarbonInterface $termStart, bool $isLifetime, int $periodMonths): CarbonInterface|Carbon|CarbonImmutable|null
    {
        if ($isLifetime || $periodMonths <= 0) {
            return null;
        }

        $anchor = RenewalAnchor::fromSettings();

        if (! $anchor->isRolling()) {
            return $anchor->resolveTermEnd($termStart, $periodMonths);
        }

        return (clone $termStart)->addMonths($periodMonths)->subDay();
    }

    /**
     * Resolve grace_expires_at from a term_end, using the tenant's configured
     * grace-day window (renewal.grace_days, default 7). Null term_end (e.g.
     * lifetime) yields no grace deadline.
     */
    public static function computeGrace(mixed $termEnd): ?Carbon
    {
        if (! $termEnd) {
            return null;
        }

        $graceDays = Settings::getInt('renewal.grace_days', 7);

        $end = $termEnd instanceof Carbon ? $termEnd : Carbon::parse($termEnd);

        return $end->copy()->endOfDay()->addDays($graceDays);
    }
}
