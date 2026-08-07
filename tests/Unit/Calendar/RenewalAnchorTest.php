<?php

namespace Tests\Unit\Calendar;

use App\Support\Calendar\RenewalAnchor;
use App\Support\Calendar\NepaliCalendar;
use Carbon\CarbonImmutable;
use Tests\TestCase;

/**
 * Unit coverage for the fixed renewal-date anchor resolver. Uses RenewalAnchor::coerce()
 * to build the value object directly (no DB / settings round-trip). The expected AD
 * dates were computed from the shared BS calendar data:
 *
 *   BS 2082: Ashadh = 31 days → Ashadh-end AD 2025-07-15, Baishakh 1 AD 2025-04-14
 *   BS 2083: Ashadh = 32 days → Ashadh-end AD 2026-07-16, Baishakh 1 AD 2026-04-14
 *   BS 2084: Ashadh = 32 days → Ashadh-end AD 2027-07-16
 */
class RenewalAnchorTest extends TestCase
{
    private function anchor(string $policy, ?int $month = null, ?int $day = null): RenewalAnchor
    {
        return RenewalAnchor::coerce($policy, $month, $day);
    }

    public function test_rolling_policy_has_no_anchor(): void
    {
        $anchor = $this->anchor(RenewalAnchor::POLICY_ROLLING);

        $this->assertTrue($anchor->isRolling());
        $this->assertNull($anchor->resolveTermEnd(CarbonImmutable::parse('2026-03-05'), 12));
    }

    public function test_ad_new_year_returns_next_january_first_strictly_after(): void
    {
        $anchor = $this->anchor(RenewalAnchor::POLICY_AD_NEW_YEAR);

        $this->assertSame(
            '2027-01-01',
            $anchor->resolveNextAnchor(CarbonImmutable::parse('2026-03-05'))->toDateString()
        );

        // Landing exactly on the anchor still advances a year (strictly after).
        $this->assertSame(
            '2027-01-01',
            $anchor->resolveNextAnchor(CarbonImmutable::parse('2026-01-01'))->toDateString()
        );
    }

    public function test_fixed_date_returns_next_recurrence_of_month_day(): void
    {
        $anchor = $this->anchor(RenewalAnchor::POLICY_FIXED_DATE, 7, 15);

        // Before this year's occurrence → this year.
        $this->assertSame(
            '2026-07-15',
            $anchor->resolveNextAnchor(CarbonImmutable::parse('2026-03-05'))->toDateString()
        );

        // After this year's occurrence → next year.
        $this->assertSame(
            '2027-07-15',
            $anchor->resolveNextAnchor(CarbonImmutable::parse('2026-08-01'))->toDateString()
        );
    }

    public function test_fixed_date_clamps_day_to_month_length(): void
    {
        // Feb 31 → clamps to the last day of February (2027 is not a leap year).
        $anchor = $this->anchor(RenewalAnchor::POLICY_FIXED_DATE, 2, 31);

        $this->assertSame(
            '2027-02-28',
            $anchor->resolveNextAnchor(CarbonImmutable::parse('2026-08-01'))->toDateString()
        );
    }

    public function test_bs_new_year_returns_next_baishakh_first(): void
    {
        $anchor = $this->anchor(RenewalAnchor::POLICY_BS_NEW_YEAR);

        // 2025-05-01 is in BS 2082 (after Baishakh 1 2082) → next is Baishakh 1 2083.
        $this->assertSame(
            '2026-04-14',
            $anchor->resolveNextAnchor(CarbonImmutable::parse('2025-05-01'))->toDateString()
        );

        // 2025-03-01 is in BS 2081 → next Baishakh 1 is 2082 (2025-04-14).
        $this->assertSame(
            '2025-04-14',
            $anchor->resolveNextAnchor(CarbonImmutable::parse('2025-03-01'))->toDateString()
        );
    }

    public function test_bs_new_year_resolved_date_is_baishakh_one(): void
    {
        $anchor = $this->anchor(RenewalAnchor::POLICY_BS_NEW_YEAR);
        $calendar = new NepaliCalendar;

        $resolved = $anchor->resolveNextAnchor(CarbonImmutable::parse('2026-02-10'));
        $bs = $calendar->toBs($resolved);

        $this->assertSame(1, $bs['month']);
        $this->assertSame(1, $bs['day']);
    }

    public function test_ashadh_end_lands_on_last_day_of_ashadh_31_day_year(): void
    {
        $anchor = $this->anchor(RenewalAnchor::POLICY_ASHADH_END);

        // From May 2025 (before Ashadh-end 2082) → 2025-07-15 (BS 2082, 31 days).
        $this->assertSame(
            '2025-07-15',
            $anchor->resolveNextAnchor(CarbonImmutable::parse('2025-05-01'))->toDateString()
        );
    }

    public function test_ashadh_end_crosses_bs_year_into_32_day_year(): void
    {
        $anchor = $this->anchor(RenewalAnchor::POLICY_ASHADH_END);

        // From Aug 2025 (past Ashadh-end 2082) → next is BS 2083's Ashadh-end,
        // which is a 32-day Ashadh → 2026-07-16.
        $this->assertSame(
            '2026-07-16',
            $anchor->resolveNextAnchor(CarbonImmutable::parse('2025-08-01'))->toDateString()
        );
    }

    public function test_ashadh_end_resolved_date_is_actually_month_end(): void
    {
        $anchor = $this->anchor(RenewalAnchor::POLICY_ASHADH_END);
        $calendar = new NepaliCalendar;

        foreach (['2025-05-01', '2025-08-01', '2026-07-16'] as $from) {
            $resolved = $anchor->resolveNextAnchor(CarbonImmutable::parse($from));
            $bs = $calendar->toBs($resolved);

            $this->assertSame(3, $bs['month'], "Anchor for {$from} must be in Ashadh (month 3)");
            $this->assertSame(
                $calendar->daysInMonth($bs['year'], 3),
                $bs['day'],
                "Anchor for {$from} must be the LAST day of Ashadh"
            );
        }
    }

    public function test_resolve_term_end_advances_two_anchors_for_24_month_period(): void
    {
        $anchor = $this->anchor(RenewalAnchor::POLICY_AD_NEW_YEAR);

        // 24 months = two anchors forward from 2026-03-05 → 2028-01-01.
        $this->assertSame(
            '2028-01-01',
            $anchor->resolveTermEnd(CarbonImmutable::parse('2026-03-05'), 24)->toDateString()
        );
    }

    public function test_unknown_policy_coerces_to_rolling(): void
    {
        $anchor = RenewalAnchor::coerce('nonsense', null, null);

        $this->assertSame(RenewalAnchor::POLICY_ROLLING, $anchor->policy);
        $this->assertTrue($anchor->isRolling());
    }
}
