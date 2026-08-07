<?php

namespace App\Support\Calendar;

use DateTimeInterface;

/**
 * Format a Gregorian (AD / ई.सं.) date for display, per locale:
 *
 *   long($date, 'en'):  "17 July 2026"
 *   long($date, 'ne'):  "१७ जुलाई २०२६"
 *
 * The Nepali sibling of BsDateFormatter — the dda navbar's logo row renders an
 * AD line directly above a BS one, and the two formatters are called on
 * adjacent lines for the same row.
 *
 * These are the GREGORIAN month names as written in Nepali (जनवरी, फेब्रुअरी …),
 * NOT the Bikram Sambat months (बैशाख, जेठ, असार …). BsDateFormatter::MONTHS and
 * config('nepali-date.bsMonths') are BS and are not interchangeable with these:
 * "जुलाई" and "साउन" are different calendars' months that merely overlap.
 *
 * Month names are PINNED here rather than read from a lang file or from ICU, for
 * the same reason BsDateFormatter pins its own:
 *
 *  - ICU (IntlDateFormatter, 'ne_NP') does have this data and agrees on the
 *    spellings, but its LONG pattern for `ne` is year-first ("२०२६ जुलाई १७"),
 *    so it cannot produce the requested day-first form without a hand-written
 *    pattern anyway — and the output would then still shift with the host's ICU
 *    version. Pinning makes the navbar read identically on every box.
 *  - __() falls back to echoing the KEY when a translation is missing, so a
 *    typo'd/dropped lang key would silently render "calendar.ad_months.7" into
 *    the live navbar. A pinned array cannot fail that way.
 *
 * Source for the spellings: Unicode CLDR `common/main/ne.xml`, gregorian
 * calendar, monthContext=format monthWidth=wide (the stand-alone context
 * inherits it). Cross-checked against ne.wikipedia.org/wiki/महिना and running
 * Nepali press usage (onlinekhabar.com). Transliteration is genuinely split in
 * two places and CLDR's choice is taken as the tie-break:
 *   - अप्रिल (CLDR, press) vs अप्रेल (ne.wikipedia)
 *   - अगस्ट (CLDR, onlinekhabar) vs अगस्त (ne.wikipedia)
 */
class AdDateFormatter
{
    /**
     * Devanagari Gregorian month names, index 0 = January (month 1) … 11 = December.
     *
     * @var array<int, string>
     */
    private const MONTHS_NE = [
        'जनवरी', 'फेब्रुअरी', 'मार्च', 'अप्रिल', 'मे', 'जुन',
        'जुलाई', 'अगस्ट', 'सेप्टेम्बर', 'अक्टोबर', 'नोभेम्बर', 'डिसेम्बर',
    ];

    /**
     * Render $date as a long AD date in $locale.
     *
     * Any locale other than 'ne' gets the English long form, matching how the
     * rest of the public site degrades to `en`.
     *
     * $date is formatted in whatever timezone it already carries — callers are
     * responsible for converting to Asia/Kathmandu first (the app runs in UTC;
     * see App\Support\Time\KathmanduDateTime::TIMEZONE).
     */
    public static function long(DateTimeInterface $date, string $locale): string
    {
        if ($locale !== 'ne') {
            return $date->format('j F Y');
        }

        $month = self::MONTHS_NE[((int) $date->format('n')) - 1];

        return sprintf(
            '%s %s %s',
            DevanagariNumerals::fromAscii($date->format('j')),
            $month,
            DevanagariNumerals::fromAscii($date->format('Y'))
        );
    }
}
