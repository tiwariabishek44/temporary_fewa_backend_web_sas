<?php

namespace Tests\Unit\Support\Phone;

use App\Support\Phone\PhoneNumber;
use PHPUnit\Framework\TestCase;

/**
 * Server-side canonical-phone definition (task-217, defense-in-depth for the
 * NCDA registration outage fixed client-side in task-205).
 *
 * {@see PhoneNumber::normalize()} is the SINGLE shared definition of the bare
 * 10-digit login form that {@see \App\Services\Auth\LoginIdentifierResolver}
 * matches on and that OtpService/SMS delivery (assertTenDigits) require. The
 * mobile client applies the identical transform before storing, so a number
 * registered on web, mobile, or the API always lands on the same stored value.
 *
 * Pure test: no Laravel bootstrap, no database — normalize() is a pure static.
 */
class PhoneNumberNormalizeTest extends TestCase
{
    /**
     * Every human formatting of the SAME Nepali mobile — with dashes, spaces,
     * parentheses, a +977 country prefix, or a 00977 prefix — collapses to the
     * identical bare 10-digit value. This is what makes the unique check catch a
     * "+977 98…" duplicate of a stored "98…" and lets the owner log in after.
     */
    public function test_all_formattings_of_one_number_collapse_to_the_same_bare_10_digits(): void
    {
        $canonical = '9843223774';

        $variants = [
            '9843223774',          // already canonical
            '98-4322-3774',        // dashes
            '98 4322 3774',        // spaces
            '(984) 322-3774',      // parentheses + space
            '+977 9843223774',     // +977, spaced -> 13 digits
            '+9779843223774',      // +977, tight  -> 13 digits
            '977-9843223774',      // 977 prefix, dashed -> 13 digits
            '009779843223774',     // 00977 prefix -> 15 digits
            '00977 9843223774',    // 00977 prefix, spaced -> 15 digits
        ];

        foreach ($variants as $variant) {
            $this->assertSame(
                $canonical,
                PhoneNumber::normalize($variant),
                "Expected [{$variant}] to normalize to {$canonical}"
            );
        }
    }

    /**
     * THE regression guard: a legitimate bare 10-digit number that merely starts
     * with the digits "977" must NOT be truncated. Only the 13-digit (977…) and
     * 15-digit (00977…) prefixed forms carry a country code.
     */
    public function test_a_bare_ten_digit_number_starting_977_is_never_truncated(): void
    {
        $this->assertSame('9771234567', PhoneNumber::normalize('9771234567'));
        $this->assertSame('9771234567', PhoneNumber::normalize('977-123-4567'));
        // And its +977 country-prefixed form (13 digits) still reduces to it.
        $this->assertSame('9771234567', PhoneNumber::normalize('+977 9771234567'));
    }

    /**
     * Non-Nepali / unexpected-length inputs are returned as pure digits, never
     * force-truncated to 10 and never rejected — so a tenant whose phones are
     * not 10-digit Nepali is not broken by normalization (registration still
     * succeeds; only the formatting characters are stripped).
     */
    public function test_non_nepali_numbers_pass_through_as_pure_digits_without_truncation(): void
    {
        $this->assertSame('14155551234', PhoneNumber::normalize('+1 415-555-1234'));   // US, 11 digits
        $this->assertSame('442012345678', PhoneNumber::normalize('+44 20 1234 5678')); // UK, 12 digits
        // A 13-digit number that does NOT start with 977 keeps all 13 digits.
        $this->assertSame('1234567890123', PhoneNumber::normalize('123-456-7890123'));
    }

    /** normalize() is idempotent: applying it twice yields the same result. */
    public function test_normalize_is_idempotent(): void
    {
        foreach (['+977 9843223774', '9843223774', '009779843223774', '+1 415-555-1234', '9771234567'] as $input) {
            $once = PhoneNumber::normalize($input);
            $this->assertSame($once, PhoneNumber::normalize($once), "Not idempotent for [{$input}]");
        }
    }

    /**
     * normalizeNullable() collapses null / blank / all-non-digit input to null
     * (so the required rule surfaces a friendly error) and canonicalizes the
     * rest — the shape the ?string $phone service write paths rely on.
     */
    public function test_normalize_nullable_collapses_blank_to_null_and_canonicalizes_the_rest(): void
    {
        $this->assertNull(PhoneNumber::normalizeNullable(null));
        $this->assertNull(PhoneNumber::normalizeNullable(''));
        $this->assertNull(PhoneNumber::normalizeNullable('   '));
        $this->assertNull(PhoneNumber::normalizeNullable('---'));
        $this->assertSame('9843223774', PhoneNumber::normalizeNullable('+977 9843223774'));
        $this->assertSame('9843223774', PhoneNumber::normalizeNullable('9843223774'));
    }
}
