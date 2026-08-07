<?php

namespace App\Support\Time;

use Carbon\Carbon;

/**
 * Helpers for converting between Kathmandu-local display strings and UTC
 * persistence values.
 *
 * The app runs in UTC (`app.timezone=UTC`), but admins type wall-clock
 * Kathmandu times into `<input type="datetime-local">` controls. Those
 * inputs send back a tz-naive string like `2026-05-25T14:00`. Calling
 * `Carbon::parse($string)` with no explicit timezone makes Carbon treat
 * that wall time as UTC, silently shifting Kathmandu-typed values by
 * 5h45m on the way into the database and breaking every downstream
 * schedule window comparison.
 *
 * Always run datetime-local input through {@see self::fromInput()} before
 * persisting it. The single source of truth lives here so future forms
 * can't regress to the naive `Carbon::parse` pattern.
 *
 * Memory: feedback_datetime_local_kathmandu (root rule).
 */
class KathmanduDateTime
{
    public const TIMEZONE = 'Asia/Kathmandu';

    /**
     * Parse a tz-naive datetime-local input string as Kathmandu time and
     * return it as a UTC Carbon instance with seconds zeroed.
     *
     * Returns null for empty input so it can be passed straight through
     * to nullable datetime DB columns.
     */
    public static function fromInput(?string $value): ?Carbon
    {
        if ($value === null || $value === '') {
            return null;
        }

        return Carbon::parse($value, self::TIMEZONE)->setSeconds(0)->utc();
    }
}
