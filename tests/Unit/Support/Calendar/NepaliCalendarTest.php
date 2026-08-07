<?php

namespace Tests\Unit\Support\Calendar;

use App\Support\Calendar\NepaliCalendar;
use Carbon\CarbonImmutable;
use Tests\TestCase; // boots app so config('nepali-date') is available

class NepaliCalendarTest extends TestCase
{
    private NepaliCalendar $cal;

    protected function setUp(): void
    {
        parent::setUp();
        $this->cal = new NepaliCalendar();
    }

    public function test_year_range_is_inside_package_bounds(): void
    {
        $this->assertSame([1970, 2099], $this->cal->yearRange());
    }

    public function test_months_localized(): void
    {
        $en = $this->cal->months('en');
        $ne = $this->cal->months('ne');
        $this->assertCount(12, $en);
        $this->assertSame(1, $en[0]['value']);
        $this->assertSame('Baishakh', $en[0]['label']);
        $this->assertSame('बैशाख', $ne[0]['label']);
    }

    public function test_days_in_month_matches_ad_day_count_oracle(): void
    {
        // Independent, non-circular oracle: a BS month's length equals the number of AD
        // days between the 1st of that BS month and the 1st of the next BS month.
        // Exclude the package's known-irregular special years (2085, 2088), where the
        // package's own conversion is internally inconsistent.
        foreach ([1971, 2000, 2050, 2080, 2081, 2090, 2099] as $y) {
            for ($m = 1; $m <= 12; $m++) {
                $ny = $m === 12 ? $y + 1 : $y;
                $nm = $m === 12 ? 1 : $m + 1;
                $first = $this->cal->toAd($y, $m, 1);
                $nextFirst = $this->cal->toAd($ny, $nm, 1);
                $this->assertNotNull($first, "toAd($y,$m,1)");
                $this->assertNotNull($nextFirst, "toAd($ny,$nm,1)");
                $oracle = (int) round($first->diffInDays($nextFirst));
                $this->assertSame($oracle, $this->cal->daysInMonth($y, $m), "days-in-month $y-$m");
                $this->assertContains($this->cal->daysInMonth($y, $m), [29, 30, 31, 32], "sane range $y-$m");
            }
        }
    }

    public function test_days_in_month_boundary_year_not_broken(): void
    {
        // Regression: the old round-trip impl returned 1 for Chaitra 2099.
        $this->assertSame(31, $this->cal->daysInMonth(2099, 12));
        $this->assertTrue($this->cal->isValid(2099, 12, 31));
        $this->assertFalse($this->cal->isValid(2099, 12, 32));
    }

    public function test_days_in_month_rejects_invalid_month(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->cal->daysInMonth(2081, 13);
    }

    public function test_round_trip_ad_bs(): void
    {
        $bs = $this->cal->toBs(CarbonImmutable::create(2024, 1, 1)); // known AD date
        $this->assertIsArray($bs);
        $back = $this->cal->toAd($bs['year'], $bs['month'], $bs['day']);
        $this->assertNotNull($back);
        $this->assertSame('2024-01-01', $back->format('Y-m-d'));
    }

    public function test_is_valid_rejects_out_of_range_year(): void
    {
        $this->assertFalse($this->cal->isValid(1900, 1, 1));
        $this->assertFalse($this->cal->isValid(2100, 13, 1));
    }

    public function test_calendar_data_for_js_shape(): void
    {
        $data = $this->cal->calendarDataForJs('en');
        $this->assertSame(1970, $data['minYear']);
        $this->assertSame(2099, $data['maxYear']);
        $this->assertCount(12, $data['months']);
        $this->assertSame($this->cal->daysInMonth(2081, 6), $data['monthDays'][2081][6]);
    }
}
