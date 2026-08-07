<?php

namespace App\Support\Reports;

use Carbon\CarbonImmutable;

class ReportDateRange
{
    /**
     * Resolve the intended date window for report filtering.
     *
     * @param  array<string, mixed>  $filters
     * @return array{0:?CarbonImmutable,1:?CarbonImmutable}
     */
    public static function resolve(array $filters): array
    {
        $today = CarbonImmutable::today();
        $preset = $filters['range'] ?? $filters['rangePreset'] ?? 'all';
        $start = null;
        $end = null;

        if (! empty($filters['year'])) {
            $year = (int) $filters['year'];
            $month = $filters['month'] ?? null;

            if ($month !== null && $month !== '') {
                $month = max(1, min(12, (int) $month));
                $start = CarbonImmutable::create($year, $month, 1)->startOfMonth();
                $end = $start->endOfMonth();
            } else {
                $start = CarbonImmutable::create($year, 1, 1)->startOfYear();
                $end = $start->endOfYear();
            }

            return [$start, $end];
        }

        switch ($preset) {
            case 'this_month':
                $start = $today->startOfMonth();
                $end = $today->endOfMonth();
                break;
            case 'this_year':
                $start = $today->startOfYear();
                $end = $today->endOfYear();
                break;
            case 'last_90_days':
                $start = $today->subDays(89)->startOfDay();
                $end = $today->endOfDay();
                break;
            case 'last_30_days':
                $start = $today->subDays(29)->startOfDay();
                $end = $today->endOfDay();
                break;
            case 'custom':
                $startInput = $filters['from'] ?? $filters['fromDate'] ?? null;
                $endInput = $filters['to'] ?? $filters['toDate'] ?? null;

                $start = self::parseDate($startInput)?->startOfDay();
                $end = self::parseDate($endInput)?->endOfDay();
                break;
            default:
                // leave nulls to represent "all time"
                break;
        }

        if ($start && $end && $start->greaterThan($end)) {
            [$start, $end] = [$end, $start];
        }

        return [$start, $end];
    }

    private static function parseDate(?string $value): ?CarbonImmutable
    {
        if (! $value) {
            return null;
        }

        try {
            return CarbonImmutable::parse($value);
        } catch (\Throwable) {
            return null;
        }
    }
}
