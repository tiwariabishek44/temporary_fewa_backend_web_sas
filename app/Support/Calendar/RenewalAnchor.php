<?php

namespace App\Support\Calendar;

use App\Models\AppSetting;
use App\Support\Settings\Settings;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * The organization's fixed renewal-date anchor policy.
 *
 * Historically every member's term rolled from their own join/anniversary date.
 * This value object lets an admin pick a SHARED calendar anchor so every member's
 * term lands on the same date (a cohort), instead of per-member anniversaries.
 *
 * Policies:
 *   - ROLLING      → no anchor; the caller keeps the legacy period_months math.
 *   - ASHADH_END   → last day of Ashadh/Aasar (BS month 3), computed per BS year
 *                    (Ashadh is 31 or 32 days depending on the year).
 *   - BS_NEW_YEAR  → Baishakh 1 (BS New Year).
 *   - AD_NEW_YEAR  → January 1 (AD New Year).
 *   - FIXED_DATE   → a recurring admin-entered AD month/day.
 *
 * resolveNextAnchor() returns the next anchor date STRICTLY AFTER a given date.
 * resolveTermEnd() walks that forward period_months worth of anchors (one anchor
 * per ~12 months) to produce a term_end, or null for the rolling policy.
 *
 * Rollout: this only affects NEW terms/renewals — existing terms are never
 * re-anchored (see the feature spec).
 */
class RenewalAnchor
{
    public const POLICY_ROLLING = 'rolling';

    public const POLICY_ASHADH_END = 'ashadh_end';

    public const POLICY_BS_NEW_YEAR = 'bs_new_year';

    public const POLICY_AD_NEW_YEAR = 'ad_new_year';

    public const POLICY_FIXED_DATE = 'fixed_date';

    /** @var list<string> */
    public const POLICIES = [
        self::POLICY_ROLLING,
        self::POLICY_ASHADH_END,
        self::POLICY_BS_NEW_YEAR,
        self::POLICY_AD_NEW_YEAR,
        self::POLICY_FIXED_DATE,
    ];

    public const POLICY_KEY = 'renewal.anchor_policy';

    public const MONTH_KEY = 'renewal.anchor_month';

    public const DAY_KEY = 'renewal.anchor_day';

    private ?NepaliCalendar $calendar = null;

    private function __construct(
        public readonly string $policy,
        public readonly ?int $month = null,
        public readonly ?int $day = null,
    ) {}

    /**
     * Build + normalize an anchor from raw inputs. An unknown policy falls back to
     * rolling. For fixed_date the month is clamped to 1-12 and the day to 1-31
     * (defaulting to 1); month/day are dropped for every other policy.
     */
    public static function coerce(mixed $policy, mixed $month, mixed $day): self
    {
        $policy = in_array($policy, self::POLICIES, true) ? $policy : self::POLICY_ROLLING;

        if ($policy !== self::POLICY_FIXED_DATE) {
            return new self($policy);
        }

        $month = is_numeric($month) ? (int) $month : 1;
        $day = is_numeric($day) ? (int) $day : 1;

        $month = max(1, min(12, $month));
        $day = max(1, min(31, $day));

        return new self($policy, $month, $day);
    }

    public static function fromSettings(): self
    {
        return self::coerce(
            Settings::renewalAnchorPolicy(),
            Settings::renewalAnchorMonth(),
            Settings::renewalAnchorDay(),
        );
    }

    public static function save(string $policy, ?int $month, ?int $day): void
    {
        $anchor = self::coerce($policy, $month, $day);

        AppSetting::updateValue(self::POLICY_KEY, ['value_string' => $anchor->policy]);

        if ($anchor->policy === self::POLICY_FIXED_DATE) {
            AppSetting::updateValue(self::MONTH_KEY, ['value_int' => $anchor->month]);
            AppSetting::updateValue(self::DAY_KEY, ['value_int' => $anchor->day]);
        } else {
            // Clear any stale fixed-date month/day so switching away from
            // fixed_date and back doesn't resurrect old values.
            AppSetting::updateValue(self::MONTH_KEY, ['value_int' => null]);
            AppSetting::updateValue(self::DAY_KEY, ['value_int' => null]);
        }

        Settings::flushCache();
    }

    public function isRolling(): bool
    {
        return $this->policy === self::POLICY_ROLLING;
    }

    /**
     * Resolve a term_end for a term that starts at $from and spans $periodMonths,
     * landing on the shared anchor. Returns null for the rolling policy (or a
     * non-positive period), signalling the caller to keep the legacy month math.
     *
     * period_months is interpreted as "how many anchors forward": one anchor per
     * ~12 months, at least one. So a 12-month type advances to the next anchor; a
     * 24-month type advances two anchors.
     */
    public function resolveTermEnd(CarbonInterface $from, int $periodMonths): ?CarbonImmutable
    {
        if ($this->isRolling() || $periodMonths <= 0) {
            return null;
        }

        $anchorsForward = max(1, (int) round($periodMonths / 12));

        $point = $this->toImmutable($from);
        for ($i = 0; $i < $anchorsForward; $i++) {
            $point = $this->resolveNextAnchor($point);
        }

        return $point;
    }

    /**
     * The next anchor date strictly after $from.
     *
     * Callers guard on isRolling() first; if invoked on a rolling anchor this
     * degrades to the AD New Year anchor rather than throwing, so it is never a
     * hard failure.
     */
    public function resolveNextAnchor(CarbonInterface $from): CarbonImmutable
    {
        $from = $this->toImmutable($from);

        return match ($this->policy) {
            self::POLICY_AD_NEW_YEAR => $this->nextAdMonthDay($from, 1, 1),
            self::POLICY_FIXED_DATE => $this->nextAdMonthDay($from, $this->month ?? 1, $this->day ?? 1),
            self::POLICY_BS_NEW_YEAR => $this->nextBsAnchor($from, fn (int $y): array => [$y, 1, 1]),
            self::POLICY_ASHADH_END => $this->nextBsAnchor(
                $from,
                fn (int $y): array => [$y, 3, $this->calendar()->daysInMonth($y, 3)]
            ),
            default => $this->nextAdMonthDay($from, 1, 1),
        };
    }

    /**
     * Next occurrence of an AD month/day strictly after $from. The day is clamped
     * to the target month's length (so e.g. day 31 in a 30-day month lands on the
     * 30th) rather than overflowing into the following month.
     */
    private function nextAdMonthDay(CarbonImmutable $from, int $month, int $day): CarbonImmutable
    {
        $candidate = $this->makeAdDate($from->year, $month, $day);

        if ($candidate->lessThanOrEqualTo($from)) {
            $candidate = $this->makeAdDate($from->year + 1, $month, $day);
        }

        return $candidate;
    }

    private function makeAdDate(int $year, int $month, int $day): CarbonImmutable
    {
        $base = CarbonImmutable::create($year, $month, 1, 0, 0, 0);
        $day = min($day, $base->daysInMonth);

        return $base->day($day)->startOfDay();
    }

    /**
     * Next BS-derived anchor strictly after $from. $bsFor maps a BS year to the
     * [year, month, day] of the anchor in that year (so Ashadh-end recomputes the
     * month length per year). We try $from's BS year first, then the next.
     *
     * @param  callable(int):array{0:int,1:int,2:int}  $bsFor
     */
    private function nextBsAnchor(CarbonImmutable $from, callable $bsFor): CarbonImmutable
    {
        $bs = $this->calendar()->toBs($from);

        if ($bs === null) {
            return $this->nextAdMonthDay($from, 1, 1);
        }

        $year = (int) $bs['year'];

        $candidate = $this->bsToAd($bsFor($year));

        if ($candidate === null || $candidate->lessThanOrEqualTo($from)) {
            $candidate = $this->bsToAd($bsFor($year + 1));
        }

        return $candidate ?? $this->nextAdMonthDay($from, 1, 1);
    }

    /**
     * @param  array{0:int,1:int,2:int}  $ymd
     */
    private function bsToAd(array $ymd): ?CarbonImmutable
    {
        [$y, $m, $d] = $ymd;

        $ad = $this->calendar()->toAd((int) $y, (int) $m, (int) $d);

        return $ad?->startOfDay();
    }

    private function toImmutable(CarbonInterface $date): CarbonImmutable
    {
        return CarbonImmutable::instance(Carbon::parse($date->toDateString()))->startOfDay();
    }

    private function calendar(): NepaliCalendar
    {
        return $this->calendar ??= new NepaliCalendar;
    }
}
