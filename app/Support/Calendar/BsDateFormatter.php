<?php

namespace App\Support\Calendar;

/**
 * Format a Bikram Sambat date (as produced by NepaliCalendar::toBs()) for
 * display on an ID card, in the long Nepali form used by the card layouts:
 *
 *   long($bs):         "२०८१ बैशाख १ गते"   (year · month · day · गते)
 *   long($bs, false):  "२०८१ बैशाख १"       (no गते suffix)
 *   slash($bs):        "२०८१/०१/०१"         (YYYY/MM/DD zero-padded, Devanagari digits)
 *
 * The approved mockup keeps `गते` on the issue/expiry dates (जारी/समाप्त मिति)
 * but omits it on the membership/join date (सदस्यता मिति) — hence the toggle.
 * `slash()` is the NCDA card's compact expiry form (समाप्ती मिति) — a numeric-only
 * `YYYY/MM/DD` in Devanagari digits, with no month name. Month names are pinned
 * here (not read from config) so the card text is stable and pixel-exact regardless
 * of the app's date-picker config spellings. Callers keep AD dates ASCII.
 */
class BsDateFormatter
{
    /**
     * Devanagari BS month names, index 0 = Baishakh (month 1) … 11 = Chaitra.
     *
     * @var array<int, string>
     */
    private const MONTHS = [
        'बैशाख', 'जेठ', 'असार', 'साउन', 'भदौ', 'असोज',
        'कात्तिक', 'मंसिर', 'पुष', 'माघ', 'फागुन', 'चैत',
    ];

    /**
     * @param  array{year:int, month:int, day:int}  $bs
     * @param  bool  $withSuffix  append the "गते" date suffix (default true)
     */
    public static function long(array $bs, bool $withSuffix = true): string
    {
        $month = self::MONTHS[$bs['month'] - 1] ?? (string) $bs['month'];

        $date = sprintf(
            '%s %s %s',
            DevanagariNumerals::fromAscii((string) $bs['year']),
            $month,
            DevanagariNumerals::fromAscii((string) $bs['day'])
        );

        return $withSuffix ? $date.' गते' : $date;
    }

    /**
     * Render a BS date as the compact slash form "YYYY/MM/DD" in Devanagari
     * digits, zero-padded (e.g. year 2084, month 1, day 1 → "२०८४/०१/०१").
     * Numeric only — no month name — for the NCDA card's समाप्ती मिति expiry.
     *
     * @param  array{year:int, month:int, day:int}  $bs
     */
    public static function slash(array $bs): string
    {
        return sprintf(
            '%s/%s/%s',
            DevanagariNumerals::fromAscii(sprintf('%04d', $bs['year'])),
            DevanagariNumerals::fromAscii(sprintf('%02d', $bs['month'])),
            DevanagariNumerals::fromAscii(sprintf('%02d', $bs['day']))
        );
    }
}
