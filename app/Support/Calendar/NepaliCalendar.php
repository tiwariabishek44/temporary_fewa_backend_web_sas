<?php

namespace App\Support\Calendar;

use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Cache;

class NepaliCalendar
{
    private const MIN_YEAR = 1970;
    private const MAX_YEAR = 2099; // one below package maxBsYear so next-month round-trips succeed

    private const MONTHS_EN = [
        'Baishakh', 'Jestha', 'Ashadh', 'Shrawan', 'Bhadra', 'Ashwin',
        'Kartik', 'Mangsir', 'Poush', 'Magh', 'Falgun', 'Chaitra',
    ];

    public function __construct(private readonly AdBsConverter $converter = new AdBsConverter()) {}

    /** @return array{0:int,1:int} */
    public function yearRange(): array
    {
        return [self::MIN_YEAR, self::MAX_YEAR];
    }

    /** @return array<int,array{value:int,label:string}> */
    public function months(string $locale): array
    {
        $ne = config('nepali-date.bsMonths'); // Devanagari names, index 0..11
        $out = [];
        foreach (range(1, 12) as $m) {
            $out[] = [
                'value' => $m,
                'label' => $locale === 'ne' ? $ne[$m - 1] : self::MONTHS_EN[$m - 1],
            ];
        }

        return $out;
    }

    public function daysInMonth(int $bsYear, int $bsMonth): int
    {
        if ($bsMonth < 1 || $bsMonth > 12) {
            throw new \InvalidArgumentException("BS month must be 1-12, got {$bsMonth}.");
        }

        // Mirrors the proshore package's (private) Converter::getBsMonthDays, reading the
        // SAME shared calendar data from config('nepali-date'). The package exposes no
        // public month-length method, and deriving the length by an AD round-trip is
        // unreliable at the year boundary (e.g. Chaitra 2099 wrongly came out as 1 day).
        $data = config('nepali-date');
        $totalYears = $bsYear + 1 - (int) $data['minBsYear'];
        $monthData = $data['extractedBsMonthData'][$bsMonth - 1];

        $yearCount = 0;
        foreach ($monthData as $i => $segment) {
            if ($segment === 0) {
                continue;
            }
            $upperIndex = $i % 2;
            $yearCount += $segment;
            if ($totalYears <= $yearCount) {
                $days = (int) $data['bsMonthUpperDays'][$bsMonth - 1][$upperIndex];
                // package-specific adjustment for two known irregular months
                if (($bsYear === 2085 && $bsMonth === 5) || ($bsYear === 2088 && $bsMonth === 5)) {
                    return $days - 2;
                }
                return $days;
            }
        }

        return (int) $data['bsMonthUpperDays'][$bsMonth - 1][1];
    }

    public function toAd(int $y, int $m, int $d): ?CarbonImmutable
    {
        $carbon = $this->converter->toAdDate($y, $m, $d);

        return $carbon ? CarbonImmutable::instance($carbon) : null;
    }

    /** @return array{year:int,month:int,day:int}|null */
    public function toBs(CarbonInterface $date): ?array
    {
        // AdBsConverter::toBsDate() requires a mutable Carbon instance
        return $this->converter->toBsDate(Carbon::instance($date));
    }

    public function isValid(int $y, int $m, int $d): bool
    {
        if ($y < self::MIN_YEAR || $y > self::MAX_YEAR || $m < 1 || $m > 12 || $d < 1) {
            return false;
        }

        return $d <= $this->daysInMonth($y, $m) && $this->toAd($y, $m, $d) !== null;
    }

    /** @return array{minYear:int,maxYear:int,months:array,monthDays:array<int,array<int,int>>} */
    public function calendarDataForJs(string $locale): array
    {
        return Cache::rememberForever("bs_calendar_js_v2_{$locale}", function () use ($locale) {
            $monthDays = [];
            foreach (range(self::MIN_YEAR, self::MAX_YEAR) as $y) {
                foreach (range(1, 12) as $m) {
                    $monthDays[$y][$m] = $this->daysInMonth($y, $m);
                }
            }

            return [
                'minYear' => self::MIN_YEAR,
                'maxYear' => self::MAX_YEAR,
                'months' => $this->months($locale),
                'monthDays' => $monthDays,
            ];
        });
    }
}
