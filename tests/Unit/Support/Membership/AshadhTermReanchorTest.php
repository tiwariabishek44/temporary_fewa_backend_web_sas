<?php

namespace Tests\Unit\Support\Membership;

use App\Support\Calendar\NepaliCalendar;
use App\Support\Membership\AshadhTermReanchor;
use Carbon\CarbonImmutable;
use Tests\TestCase;

/**
 * DB-free unit coverage for the one-shot "end-of-Ashadh" re-anchor rule
 * (AshadhTermReanchor::firstAshadhEndOnOrAfter). This is the correctness gate for
 * the membership:reanchor-terms backfill.
 *
 * Expected AD dates come from the shared BS calendar data:
 *   BS 2082: Ashadh = 31 days → Ashadh-end AD 2025-07-15
 *   BS 2083: Ashadh = 32 days → Ashadh-end AD 2026-07-16
 *   BS 2084: Ashadh = 32 days → Ashadh-end AD 2027-07-16
 *
 * Rule ("never shorten, round up"): the new term_end is the FIRST Ashadh month-end
 * ON OR AFTER the current term_end.
 */
class AshadhTermReanchorTest extends TestCase
{
    private const ASHADH = 3;

    private function reanchor(string $termEnd): CarbonImmutable
    {
        return AshadhTermReanchor::firstAshadhEndOnOrAfter(CarbonImmutable::parse($termEnd));
    }

    public function test_the_explicit_anchor_is_ashadh_end_not_from_settings(): void
    {
        // The rule must build the ashadh_end anchor explicitly, so it is correct even
        // before the tenant flips renewal.anchor_policy.
        $this->assertSame(
            \App\Support\Calendar\RenewalAnchor::POLICY_ASHADH_END,
            AshadhTermReanchor::anchor()->policy,
        );
    }

    public function test_mid_bs_year_term_end_rounds_up_to_the_upcoming_ashadh_end(): void
    {
        // 2025-05-01 sits inside BS 2082 before its Ashadh-end → the upcoming
        // Ashadh-end (BS 2082, a 31-day Ashadh) = 2025-07-15.
        $this->assertSame('2025-07-15', $this->reanchor('2025-05-01')->toDateString());
    }

    public function test_term_end_already_on_ashadh_end_is_unchanged_and_idempotent(): void
    {
        // A term_end already sitting on an Ashadh-end must resolve to ITSELF.
        $this->assertSame('2025-07-15', $this->reanchor('2025-07-15')->toDateString());
        $this->assertSame('2026-07-16', $this->reanchor('2026-07-16')->toDateString());

        // Idempotency: re-applying the rule to a re-anchored result is a no-op.
        $once = $this->reanchor('2025-05-01');          // 2025-07-15
        $twice = $this->reanchor($once->toDateString()); // must stay 2025-07-15
        $this->assertSame($once->toDateString(), $twice->toDateString());
    }

    public function test_day_after_an_ashadh_end_rounds_up_to_the_next_fiscal_year(): void
    {
        // One day past BS 2082's Ashadh-end → the NEXT Ashadh-end (BS 2083, 32-day)
        // = 2026-07-16. Proves the boundary is inclusive of the current end only.
        $this->assertSame('2026-07-16', $this->reanchor('2025-07-16')->toDateString());
        $this->assertSame('2026-07-16', $this->reanchor('2025-08-01')->toDateString());
    }

    public function test_term_end_more_than_a_year_out_lands_on_the_correct_later_ashadh_end(): void
    {
        // A term_end well past the first fiscal line proves the rule is ">= term_end",
        // NOT "= this BS year's" — it does not snap backward to an already-passed end.
        // 2026-05-01 (BS 2083, before its Ashadh-end) → 2026-07-16.
        $this->assertSame('2026-07-16', $this->reanchor('2026-05-01')->toDateString());

        // 2027-01-01 (BS 2083, after its Ashadh-end) → BS 2084's Ashadh-end = 2027-07-16.
        $this->assertSame('2027-07-16', $this->reanchor('2027-01-01')->toDateString());
    }

    public function test_result_is_the_true_last_day_of_ashadh_across_31_and_32_day_years(): void
    {
        $cal = new NepaliCalendar;

        // Feed dates that resolve into a 31-day Ashadh year (2082) and 32-day years
        // (2083, 2084); assert each result is genuinely the last day of Ashadh.
        foreach (['2025-05-01', '2025-08-01', '2027-01-01'] as $termEnd) {
            $resolved = $this->reanchor($termEnd);
            $bs = $cal->toBs($resolved);

            $this->assertSame(self::ASHADH, $bs['month'], "Result for {$termEnd} must be in Ashadh (BS month 3)");
            $this->assertSame(
                $cal->daysInMonth($bs['year'], self::ASHADH),
                $bs['day'],
                "Result for {$termEnd} must be the LAST day of Ashadh (31- or 32-day aware)"
            );
        }
    }

    public function test_the_new_end_is_never_before_the_current_term_end(): void
    {
        // "Never shorten": across a spread of term_ends the result is always >= input.
        foreach (['2024-11-20', '2025-05-01', '2025-07-15', '2025-12-31', '2026-05-01', '2027-01-01'] as $termEnd) {
            $resolved = $this->reanchor($termEnd);
            $this->assertTrue(
                $resolved->greaterThanOrEqualTo(CarbonImmutable::parse($termEnd)->startOfDay()),
                "Re-anchored end {$resolved->toDateString()} must not be before term_end {$termEnd}"
            );
        }
    }
}
