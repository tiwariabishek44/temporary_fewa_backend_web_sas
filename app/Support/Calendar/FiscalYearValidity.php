<?php

namespace App\Support\Calendar;

use Carbon\CarbonInterface;
use Throwable;

/**
 * Nepali fiscal-year validity rule for ID cards.
 *
 * THE RULE (owner intent — confirm at Verify)
 * -------------------------------------------
 * A Nepali fiscal year runs Shrawan 1 → **Ashadh (असार, BS month 3) month-end**.
 * The membership renewal "Ashadh-end" anchor (App\Support\Calendar\RenewalAnchor
 * ::POLICY_ASHADH_END) already lands every term_end on that exact day, so a
 * card's `valid_until` (= the current term's term_end) already carries the
 * fiscal-year end. This helper does NOT recompute or override that date — it
 * only recognises + FORMATS it.
 *
 * When `valid_until` falls on Ashadh month-end, the card should print the
 * validity as:
 *
 *      ‹Devanagari BS year› असार मसान्त        e.g. "२०८२ असार मसान्त"
 *
 * i.e. "end of Ashadh <year>" (मसान्त = month-end) instead of the literal
 * "असार ३१ गते" / "असार ३२ गते" — because Ashadh is 31 or 32 days depending on
 * the BS year, so "मसान्त" is both the fiscal-year-correct and visually stable
 * label. For any other date this helper returns null and the caller keeps its
 * normal long-BS formatting (BsDateFormatter::long()).
 *
 * WHY A HELPER (not inlined in the Renderer)
 * ------------------------------------------
 * The `{{valid_bs}}` token value is computed inside App\Services\IdCards\Renderer
 * (a fixed-map token that always wins over the payload), so the Ashadh-month-end
 * display swap must happen on the Renderer's long-BS path. This helper is the
 * single, unit-tested source of truth for the rule so that path can call ONE
 * method (`FiscalYearValidity::maybeLabel($date) ?? $normalLongBs`) without
 * re-deriving the fiscal-year logic.
 *
 * Graceful: never throws. Out-of-range / unparseable dates → not a FY-end.
 */
class FiscalYearValidity
{
    /** Ashadh is the 3rd Bikram Sambat month (Baishakh = 1). */
    private const ASHADH = 3;

    private const MONTH_NAME = 'असार';

    /** "मसान्त" = month-end (the fiscal-year end marker). */
    private const MONTH_END_WORD = 'मसान्त';

    public function __construct(private readonly NepaliCalendar $calendar = new NepaliCalendar) {}

    /**
     * True when the AD date maps to the LAST day of Ashadh (BS month 3) — i.e.
     * the Nepali fiscal-year end. False for any other date, or when the date is
     * outside the supported BS range / cannot be converted.
     */
    public function isNepaliFyEnd(?CarbonInterface $date): bool
    {
        if ($date === null) {
            return false;
        }

        try {
            $bs = $this->calendar->toBs($date);
        } catch (Throwable) {
            return false;
        }

        if ($bs === null || (int) $bs['month'] !== self::ASHADH) {
            return false;
        }

        try {
            $lastDay = $this->calendar->daysInMonth((int) $bs['year'], self::ASHADH);
        } catch (Throwable) {
            return false;
        }

        return (int) $bs['day'] === $lastDay;
    }

    /**
     * The fiscal-year-end validity label "‹year› असार मसान्त" (Devanagari year),
     * or null when the date is not an Ashadh month-end. Callers fall back to
     * their normal long-BS formatting on null.
     */
    public function maybeLabel(?CarbonInterface $date): ?string
    {
        if (! $this->isNepaliFyEnd($date)) {
            return null;
        }

        $bs = $this->calendar->toBs($date);

        return sprintf(
            '%s %s %s',
            DevanagariNumerals::fromAscii((string) $bs['year']),
            self::MONTH_NAME,
            self::MONTH_END_WORD,
        );
    }
}
