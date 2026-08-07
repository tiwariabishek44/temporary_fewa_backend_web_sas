<?php

namespace Tests\Unit\Services\Loans;

use App\Services\Loans\LoanScheduleCalculator;
use Carbon\Carbon;
use Tests\TestCase;

class LoanScheduleCalculatorTest extends TestCase
{
    private LoanScheduleCalculator $calculator;

    protected function setUp(): void
    {
        parent::setUp();
        $this->calculator = new LoanScheduleCalculator;
    }

    public function test_generates_correct_number_of_installments(): void
    {
        $schedule = $this->calculator->calculate(50000, 12, 10, Carbon::parse('2026-06-01'));

        $this->assertCount(10, $schedule);
    }

    public function test_first_installment_has_correct_structure(): void
    {
        $schedule = $this->calculator->calculate(50000, 12, 10, Carbon::parse('2026-06-01'));
        $first = $schedule[0];

        $this->assertEquals(1, $first['installment_number']);
        $this->assertEquals('2026-06-01', $first['due_date']);
        $this->assertEquals(50000.0, $first['opening_balance']);
        $this->assertGreaterThan(0, $first['interest_amount']);
        $this->assertGreaterThan(0, $first['principal_amount']);
        $this->assertGreaterThan(0, $first['installment_amount']);
    }

    public function test_closing_balance_of_last_installment_is_zero(): void
    {
        $schedule = $this->calculator->calculate(50000, 12, 10, Carbon::parse('2026-06-01'));
        $last = end($schedule);

        $this->assertEquals(0.0, $last['closing_balance']);
    }

    public function test_emi_formula_accuracy_for_known_values(): void
    {
        // NPR 50000 at 12% annual for 10 months
        // Expected monthly rate: 1%
        // EMI = 50000 * 0.01 * (1.01^10) / (1.01^10 - 1) ≈ 5279.10
        $schedule = $this->calculator->calculate(50000, 12, 10, Carbon::parse('2026-06-01'));

        $installmentAmount = $schedule[0]['installment_amount'];
        $this->assertEqualsWithDelta(5279.10, $installmentAmount, 1.0);
    }

    public function test_interest_portion_decreases_over_time(): void
    {
        $schedule = $this->calculator->calculate(50000, 12, 10, Carbon::parse('2026-06-01'));

        // Interest on first installment should be higher than last
        $this->assertGreaterThan($schedule[count($schedule) - 1]['interest_amount'], $schedule[0]['interest_amount']);
    }

    public function test_zero_interest_rate_divides_principal_evenly(): void
    {
        $schedule = $this->calculator->calculate(12000, 0, 12, Carbon::parse('2026-06-01'));

        $this->assertCount(12, $schedule);
        foreach ($schedule as $row) {
            $this->assertEquals(0.0, $row['interest_amount']);
        }
        $this->assertEquals(0.0, end($schedule)['closing_balance']);
    }

    public function test_total_payable_equals_sum_of_installments(): void
    {
        $schedule = $this->calculator->calculate(50000, 12, 10, Carbon::parse('2026-06-01'));

        $sumOfInstallments = array_sum(array_column($schedule, 'installment_amount'));
        $totalPayable = $this->calculator->totalPayable($schedule);

        $this->assertEqualsWithDelta($sumOfInstallments, $totalPayable, 0.01);
    }

    public function test_due_dates_increment_monthly(): void
    {
        $schedule = $this->calculator->calculate(50000, 12, 3, Carbon::parse('2026-06-15'));

        $this->assertEquals('2026-06-15', $schedule[0]['due_date']);
        $this->assertEquals('2026-07-15', $schedule[1]['due_date']);
        $this->assertEquals('2026-08-15', $schedule[2]['due_date']);
    }

    public function test_monthly_due_dates_clamp_to_month_end_without_overflow(): void
    {
        // First due on Jan 31: later months must clamp to the month end
        // (Feb 28) rather than overflow into the next month (Mar 3).
        $schedule = $this->calculator->calculate(30000, 0, 3, Carbon::parse('2026-01-31'));

        $this->assertSame('2026-01-31', $schedule[0]['due_date']);
        $this->assertSame('2026-02-28', $schedule[1]['due_date']);
        $this->assertSame('2026-03-31', $schedule[2]['due_date']);
    }

    public function test_throws_on_negative_principal(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->calculator->calculate(-1000, 12, 10, Carbon::parse('2026-06-01'));
    }

    public function test_throws_on_zero_months(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->calculator->calculate(50000, 12, 0, Carbon::parse('2026-06-01'));
    }

    public function test_weekly_schedule_steps_dates_by_seven_days(): void
    {
        $schedule = $this->calculator->calculate(
            50000,
            12,
            4,
            Carbon::parse('2026-06-01'),
            'weeks',
            1,
        );

        $this->assertCount(4, $schedule);
        $this->assertEquals('2026-06-01', $schedule[0]['due_date']);
        $this->assertEquals('2026-06-08', $schedule[1]['due_date']);
        $this->assertEquals('2026-06-15', $schedule[2]['due_date']);
        $this->assertEquals('2026-06-22', $schedule[3]['due_date']);
        $this->assertEqualsWithDelta(0.0, end($schedule)['closing_balance'], 0.01);
    }

    public function test_quarterly_schedule_steps_dates_by_three_months(): void
    {
        $schedule = $this->calculator->calculate(
            100000,
            12,
            4,
            Carbon::parse('2026-06-15'),
            'months',
            3,
        );

        $this->assertCount(4, $schedule);
        $this->assertEquals('2026-06-15', $schedule[0]['due_date']);
        $this->assertEquals('2026-09-15', $schedule[1]['due_date']);
        $this->assertEquals('2026-12-15', $schedule[2]['due_date']);
        $this->assertEquals('2027-03-15', $schedule[3]['due_date']);
        $this->assertEqualsWithDelta(0.0, end($schedule)['closing_balance'], 0.01);
    }

    public function test_quarterly_schedule_uses_quarterly_periodic_rate(): void
    {
        // 100k @ 12% annual for 4 quarters -> quarterly rate 3% -> EMI ~ 26,902.7
        $schedule = $this->calculator->calculate(
            100000,
            12,
            4,
            Carbon::parse('2026-06-15'),
            'months',
            3,
        );

        $this->assertEqualsWithDelta(26902.7, $schedule[0]['installment_amount'], 1.0);
    }

    public function test_every_45_days_steps_dates_correctly(): void
    {
        $schedule = $this->calculator->calculate(
            50000,
            12,
            3,
            Carbon::parse('2026-06-01'),
            'days',
            45,
        );

        $this->assertEquals('2026-06-01', $schedule[0]['due_date']);
        $this->assertEquals('2026-07-16', $schedule[1]['due_date']);
        $this->assertEquals('2026-08-30', $schedule[2]['due_date']);
    }

    public function test_throws_on_unsupported_interval_unit(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->calculator->calculate(50000, 12, 10, Carbon::parse('2026-06-01'), 'years', 1);
    }
}
