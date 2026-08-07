<?php

namespace App\Services\Loans;

use App\Models\LoanRepaymentFrequency;
use Carbon\Carbon;
use InvalidArgumentException;

class LoanScheduleCalculator
{
    /**
     * Generate a reducing-balance EMI repayment schedule for any periodic
     * frequency (days / weeks / months).
     *
     * @param  string  $intervalUnit  one of LoanRepaymentFrequency::UNITS
     * @param  int  $intervalCount  >= 1
     * @return array<int, array{
     *   installment_number: int,
     *   due_date: string,
     *   opening_balance: float,
     *   principal_amount: float,
     *   interest_amount: float,
     *   installment_amount: float,
     *   closing_balance: float,
     * }>
     */
    public function calculate(
        float $principal,
        float $annualRate,
        int $periods,
        Carbon $firstDueDate,
        string $intervalUnit = LoanRepaymentFrequency::UNIT_MONTHS,
        int $intervalCount = 1,
    ): array {
        if ($principal <= 0 || $periods <= 0) {
            throw new InvalidArgumentException('Principal and number of periods must be positive.');
        }

        if ($annualRate < 0) {
            throw new InvalidArgumentException('Annual interest rate cannot be negative.');
        }

        if (! in_array($intervalUnit, LoanRepaymentFrequency::UNITS, true)) {
            throw new InvalidArgumentException("Unsupported interval unit: {$intervalUnit}");
        }

        if ($intervalCount < 1) {
            throw new InvalidArgumentException('Interval count must be at least 1.');
        }

        $periodsPerYear = $this->periodsPerYear($intervalUnit, $intervalCount);

        if ($annualRate == 0) {
            return $this->buildZeroRateSchedule($principal, $periods, $firstDueDate, $intervalUnit, $intervalCount);
        }

        $periodicRate = $annualRate / $periodsPerYear / 100;
        $emi = $this->calculateEmi($principal, $periodicRate, $periods);

        $schedule = [];
        $balance = $principal;

        for ($i = 1; $i <= $periods; $i++) {
            $openingBalance = $balance;
            $interestAmount = round($openingBalance * $periodicRate, 2);
            $principalAmount = round($emi - $interestAmount, 2);

            // Final installment: adjust for rounding drift so closing balance = 0
            if ($i === $periods) {
                $principalAmount = $openingBalance;
                $installmentAmount = round($principalAmount + $interestAmount, 2);
            } else {
                $installmentAmount = round($emi, 2);
            }

            $closingBalance = round($openingBalance - $principalAmount, 2);
            if ($closingBalance < 0) {
                $closingBalance = 0.0;
            }

            $schedule[] = [
                'installment_number' => $i,
                'due_date' => $this->stepDate($firstDueDate, $intervalUnit, $intervalCount, $i - 1)->toDateString(),
                'opening_balance' => $openingBalance,
                'principal_amount' => $principalAmount,
                'interest_amount' => $interestAmount,
                'installment_amount' => $installmentAmount,
                'closing_balance' => $closingBalance,
            ];

            $balance = $closingBalance;
        }

        return $schedule;
    }

    private function calculateEmi(float $principal, float $periodicRate, int $periods): float
    {
        $factor = (1 + $periodicRate) ** $periods;

        return ($principal * $periodicRate * $factor) / ($factor - 1);
    }

    private function buildZeroRateSchedule(
        float $principal,
        int $periods,
        Carbon $firstDueDate,
        string $intervalUnit,
        int $intervalCount,
    ): array {
        $installment = round($principal / $periods, 2);
        $schedule = [];
        $balance = $principal;

        for ($i = 1; $i <= $periods; $i++) {
            $openingBalance = $balance;
            $principalAmount = ($i === $periods) ? $openingBalance : $installment;
            $closingBalance = round($openingBalance - $principalAmount, 2);

            $schedule[] = [
                'installment_number' => $i,
                'due_date' => $this->stepDate($firstDueDate, $intervalUnit, $intervalCount, $i - 1)->toDateString(),
                'opening_balance' => $openingBalance,
                'principal_amount' => $principalAmount,
                'interest_amount' => 0.0,
                'installment_amount' => $principalAmount,
                'closing_balance' => $closingBalance,
            ];

            $balance = $closingBalance;
        }

        return $schedule;
    }

    private function periodsPerYear(string $intervalUnit, int $intervalCount): float
    {
        return match ($intervalUnit) {
            LoanRepaymentFrequency::UNIT_DAYS => 365.0 / $intervalCount,
            LoanRepaymentFrequency::UNIT_WEEKS => 52.0 / $intervalCount,
            LoanRepaymentFrequency::UNIT_MONTHS => 12.0 / $intervalCount,
        };
    }

    private function stepDate(Carbon $firstDueDate, string $intervalUnit, int $intervalCount, int $stepsFromFirst): Carbon
    {
        $date = $firstDueDate->copy();

        if ($stepsFromFirst === 0) {
            return $date;
        }

        $delta = $intervalCount * $stepsFromFirst;

        return match ($intervalUnit) {
            LoanRepaymentFrequency::UNIT_DAYS => $date->addDays($delta),
            LoanRepaymentFrequency::UNIT_WEEKS => $date->addWeeks($delta),
            // No-overflow: a Jan-31 start must land on Feb 28, not spill into
            // March. Each date is derived from firstDueDate (not cumulative),
            // so there is no compounding drift.
            LoanRepaymentFrequency::UNIT_MONTHS => $date->addMonthsNoOverflow($delta),
        };
    }

    public function totalPayable(array $schedule): float
    {
        return (float) array_sum(array_column($schedule, 'installment_amount'));
    }

    public function totalInterest(array $schedule): float
    {
        return (float) array_sum(array_column($schedule, 'interest_amount'));
    }
}
