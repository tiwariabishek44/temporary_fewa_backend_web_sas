<?php

namespace Tests\Unit\Support\Calendar;

use App\Support\Calendar\FiscalYearValidity;
use App\Support\Calendar\NepaliCalendar;
use Tests\TestCase;

/**
 * DB-free: exercises the Ashadh-month-end (Nepali fiscal-year end) rule purely
 * through the calendar helpers. Dates are derived from NepaliCalendar itself so
 * the test stays correct whether Ashadh is 31 or 32 days in a given BS year.
 */
class FiscalYearValidityTest extends TestCase
{
    private const ASHADH = 3;

    private function calendar(): NepaliCalendar
    {
        return new NepaliCalendar;
    }

    private function ashadhEndAd(int $bsYear): \Carbon\CarbonInterface
    {
        $cal = $this->calendar();
        $lastDay = $cal->daysInMonth($bsYear, self::ASHADH);

        return $cal->toAd($bsYear, self::ASHADH, $lastDay);
    }

    public function test_recognises_ashadh_month_end_as_fiscal_year_end(): void
    {
        $helper = new FiscalYearValidity;

        $this->assertTrue($helper->isNepaliFyEnd($this->ashadhEndAd(2082)));
        $this->assertSame('२०८२ असार मसान्त', $helper->maybeLabel($this->ashadhEndAd(2082)));
    }

    public function test_day_before_ashadh_end_is_not_fiscal_year_end(): void
    {
        $helper = new FiscalYearValidity;
        $cal = $this->calendar();
        $lastDay = $cal->daysInMonth(2082, self::ASHADH);
        $penultimate = $cal->toAd(2082, self::ASHADH, $lastDay - 1);

        $this->assertFalse($helper->isNepaliFyEnd($penultimate));
        $this->assertNull($helper->maybeLabel($penultimate));
    }

    public function test_other_month_end_is_not_fiscal_year_end(): void
    {
        $helper = new FiscalYearValidity;
        $cal = $this->calendar();
        // Baishakh (month 1) end — not the fiscal-year end.
        $baishakhEnd = $cal->toAd(2082, 1, $cal->daysInMonth(2082, 1));

        $this->assertFalse($helper->isNepaliFyEnd($baishakhEnd));
        $this->assertNull($helper->maybeLabel($baishakhEnd));
    }

    public function test_null_date_is_not_fiscal_year_end(): void
    {
        $helper = new FiscalYearValidity;

        $this->assertFalse($helper->isNepaliFyEnd(null));
        $this->assertNull($helper->maybeLabel(null));
    }
}
