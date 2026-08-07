<?php

namespace Tests\Unit\Support\Membership;

use App\Support\Calendar\NepaliCalendar;
use App\Support\Membership\AshadhTermReanchor;
use Carbon\CarbonImmutable;
use Tests\TestCase;

/**
 * DB-free unit coverage for AshadhTermReanchor::alignToAshadh — the "round UP to the
 * Ashadh fiscal line, with a bounded snap-back" rule that repairs the round-up overshoot
 * WITHOUT breaking never-shorten.
 *
 * Background: an unconditional round-up (firstAshadhEndOnOrAfter) pushed a term whose end
 * sat a FEW DAYS PAST a masanta a WHOLE BS year forward — a member who joined just after
 * Ashadh ended up with a ~2-year ("doubled") term. alignToAshadh rounds UP by default
 * (so any mid-cycle end is never shortened) and applies a small snap-back ONLY within the
 * boundary tolerance PAST a masanta — exactly the over-extension the bug produced. A pure
 * "nearest" rule was rejected: it could snap a legitimate mid-cycle end backward by up to
 * ~half a year.
 *
 * Ashadh-end (असार मसान्त) AD dates from the shared BS calendar:
 *   BS 2082: Ashadh = 31 days → 2025-07-15
 *   BS 2083: Ashadh = 32 days → 2026-07-16
 *   BS 2084: Ashadh = 32 days → 2027-07-16
 *   BS 2085: Ashadh = 31 days → 2028-07-15
 */
class AlignToAshadhTest extends TestCase
{
    private const ASHADH = 3;

    private function align(string $date): CarbonImmutable
    {
        return AshadhTermReanchor::alignToAshadh(CarbonImmutable::parse($date));
    }

    public function test_a_date_already_on_a_masanta_returns_itself(): void
    {
        foreach (['2025-07-15', '2026-07-16', '2027-07-16', '2028-07-15'] as $masanta) {
            $this->assertSame($masanta, $this->align($masanta)->toDateString());
        }
    }

    public function test_a_few_days_past_a_masanta_snaps_back_to_it(): void
    {
        // The overshoot inputs: a natural end a few days past the masanta must snap BACK,
        // not leap a full fiscal year forward.
        $this->assertSame('2027-07-16', $this->align('2027-07-18')->toDateString());
        $this->assertSame('2027-07-16', $this->align('2027-07-20')->toDateString());
        $this->assertSame('2026-07-16', $this->align('2026-07-19')->toDateString());
        $this->assertSame('2026-07-16', $this->align('2026-07-21')->toDateString());
    }

    public function test_well_past_a_masanta_beyond_tolerance_rounds_up_and_never_shortens(): void
    {
        // ANTI-REGRESSION (Finding 1): a legit mid-cycle end well past the previous
        // masanta (91 days) must ROUND UP to the next fiscal line, NOT be snapped
        // backward. A pure-nearest rule would have shortened this to 2026-07-16.
        $result = $this->align('2026-10-15');
        $this->assertSame('2027-07-16', $result->toDateString());
        $this->assertNotSame('2026-07-16', $result->toDateString());
        $this->assertTrue(
            $result->greaterThanOrEqualTo(CarbonImmutable::parse('2026-10-15')->startOfDay()),
            'A mid-cycle end beyond the tolerance must never be shortened.'
        );

        // A date well before the upcoming masanta also rounds forward to it.
        $this->assertSame('2027-07-16', $this->align('2027-05-01')->toDateString());
    }

    public function test_the_boundary_tolerance_is_inclusive_at_35_days(): void
    {
        // 2026-07-16 + 35 days = 2026-08-20 → within tolerance → snap back to 2026-07-16.
        $this->assertSame('2026-07-16', $this->align('2026-08-20')->toDateString());
        // 2026-07-16 + 36 days = 2026-08-21 → beyond tolerance → round up to 2027-07-16.
        $this->assertSame('2027-07-16', $this->align('2026-08-21')->toDateString());
    }

    public function test_the_tolerance_is_configurable(): void
    {
        // With a 1-day tolerance, 2 days past a masanta is beyond it → round UP.
        $this->assertSame(
            '2028-07-15',
            AshadhTermReanchor::alignToAshadh(CarbonImmutable::parse('2027-07-18'), 1)->toDateString()
        );
        // With a 5-day tolerance, the same 2-days-past end snaps back.
        $this->assertSame(
            '2027-07-16',
            AshadhTermReanchor::alignToAshadh(CarbonImmutable::parse('2027-07-18'), 5)->toDateString()
        );
    }

    public function test_it_repairs_the_doubled_boundary_join_term(): void
    {
        // The confirmed prod case: a member with term_start 2026-07-19 and a 12-month type
        // has a natural (rolling) end of 2026-07-19 + 12mo − 1 day = 2027-07-18 (addMonths,
        // matching the live term math). Round-up pushed that to 2028-07-15 (a whole extra
        // fiscal year — the bug); align snaps it back to 2027-07-16, exactly as the live
        // creation path produces.
        $rollingEnd = CarbonImmutable::parse('2026-07-19')->addMonths(12)->subDay();
        $this->assertSame('2027-07-18', $rollingEnd->toDateString());

        $correct = AshadhTermReanchor::alignToAshadh($rollingEnd);
        $this->assertSame('2027-07-16', $correct->toDateString());
        $this->assertNotSame('2028-07-15', $correct->toDateString());
    }

    public function test_it_never_shortens_an_input_by_more_than_the_tolerance(): void
    {
        // Core invariant: align rounds up (result ≥ input) except for the bounded
        // snap-back, which can only shorten by at most BOUNDARY_TOLERANCE_DAYS.
        foreach ([
            '2025-01-10', '2025-05-01', '2025-07-16', '2025-08-01', '2025-12-31',
            '2026-01-14', '2026-07-19', '2026-10-15', '2027-05-01', '2027-07-18', '2027-07-20',
        ] as $date) {
            $input = CarbonImmutable::parse($date, 'UTC')->startOfDay();
            $result = CarbonImmutable::parse($this->align($date)->toDateString(), 'UTC')->startOfDay();
            $delta = intdiv($result->getTimestamp() - $input->getTimestamp(), 86400);

            $this->assertGreaterThanOrEqual(
                -AshadhTermReanchor::BOUNDARY_TOLERANCE_DAYS,
                $delta,
                "alignToAshadh({$date}) shortened by {$delta} days — more than the tolerance allows."
            );
        }
    }

    public function test_result_is_always_the_true_last_day_of_ashadh(): void
    {
        $cal = new NepaliCalendar;

        foreach (['2025-05-01', '2027-07-18', '2026-10-15', '2027-05-01', '2028-06-01'] as $date) {
            $resolved = $this->align($date);
            $bs = $cal->toBs($resolved);

            $this->assertSame(self::ASHADH, $bs['month'], "Result for {$date} must be in Ashadh (BS month 3)");
            $this->assertSame(
                $cal->daysInMonth($bs['year'], self::ASHADH),
                $bs['day'],
                "Result for {$date} must be the LAST day of Ashadh (31- or 32-day aware)"
            );
        }
    }
}
