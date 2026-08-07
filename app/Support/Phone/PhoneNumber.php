<?php

namespace App\Support\Phone;

use App\Support\Phone\Exceptions\InvalidPhoneNumberException;

class PhoneNumber
{
    /**
     * Strip all non-digit characters from the raw input.
     */
    public static function digits(string $raw): string
    {
        return preg_replace('/\D+/', '', $raw) ?? '';
    }

    /**
     * Canonicalize a raw phone into the bare 10-digit form the login stack
     * expects. This is the SINGLE shared definition of "canonical phone":
     * {@see LoginIdentifierResolver} matches `where('phone', digits(input))`
     * only when the input is exactly 10 digits, and OtpService / SMS delivery
     * call {@see assertTenDigits()} — so the whole backend already treats the
     * stored phone as a bare 10-digit Nepali mobile. The mobile client
     * (task-205 `PhoneNumber.normalize`) applies the identical transform before
     * storing, so a number registered on web, on mobile, or via the API always
     * lands on the same stored value and logs in the same way.
     *
     * Rules (order matters):
     *   1. Strip every non-digit character (spaces, dashes, parentheses, '+').
     *   2. If the result is a Nepal country-code-prefixed mobile — 13 digits
     *      beginning "977", or 15 digits beginning "00977" — drop that prefix so
     *      "+977 98XXXXXXXX" collapses to the bare 10-digit "98XXXXXXXX".
     *
     * A bare 10-digit number that merely happens to start with "977"
     * (e.g. "9771234567") is NEVER truncated — only the 13/15-digit prefixed
     * forms are treated as carrying a country code. Non-Nepali / unexpected
     * lengths are returned as pure digits, untouched beyond step 1: this method
     * never forces a length, never rejects, and is idempotent
     * (normalize(normalize(x)) === normalize(x)), so it is safe to apply at
     * every write path regardless of the tenant's phone conventions.
     */
    public static function normalize(string $raw): string
    {
        $digits = self::digits($raw);

        if (strlen($digits) === 13 && str_starts_with($digits, '977')) {
            return substr($digits, 3);
        }

        if (strlen($digits) === 15 && str_starts_with($digits, '00977')) {
            return substr($digits, 5);
        }

        return $digits;
    }

    /**
     * Null/blank-safe {@see normalize()} for optional phone inputs: `null` and
     * an all-non-digit / empty string collapse to `null`; anything else is
     * canonicalized. Convenient for the `?string $phone` service write paths.
     */
    public static function normalizeNullable(?string $raw): ?string
    {
        if ($raw === null) {
            return null;
        }

        $normalized = self::normalize($raw);

        return $normalized === '' ? null : $normalized;
    }

    /**
     * Validate that the number contains exactly 10 digits and return the sanitized digits.
     */
    public static function assertTenDigits(string $raw): string
    {
        $digits = self::digits($raw);

        if (strlen($digits) !== 10) {
            throw new InvalidPhoneNumberException('Phone number must be exactly 10 digits.');
        }

        return $digits;
    }

    /**
     * Determine whether the input can be sanitized into a 10-digit number.
     */
    public static function isTenDigits(string $raw): bool
    {
        return strlen(self::digits($raw)) === 10;
    }
}
