<?php

namespace Tests\Unit\Calendar;

use App\Support\Calendar\DevanagariNumerals;
use Tests\TestCase;

/**
 * DevanagariNumerals::fromAscii() remaps ONLY the ten ASCII digits to their
 * Devanagari counterparts, leaving every other character intact — the property
 * the ID-card BS date tokens rely on (dates get Devanagari digits; "Lifetime"
 * and separators survive). Pure helper, no DB.
 */
class DevanagariNumeralsTest extends TestCase
{
    public function test_converts_each_ascii_digit(): void
    {
        $this->assertSame('०१२३४५६७८९', DevanagariNumerals::fromAscii('0123456789'));
    }

    public function test_converts_a_bs_date_string_but_keeps_separators(): void
    {
        $this->assertSame('२०८१-०३-१५', DevanagariNumerals::fromAscii('2081-03-15'));
    }

    public function test_leaves_non_digit_words_untouched(): void
    {
        // "Lifetime" carries no digits, so it must pass through unchanged.
        $this->assertSame('Lifetime', DevanagariNumerals::fromAscii('Lifetime'));
    }

    public function test_only_digits_change_in_a_mixed_string(): void
    {
        $this->assertSame('मिति: २०८१', DevanagariNumerals::fromAscii('मिति: 2081'));
    }

    public function test_empty_string_stays_empty(): void
    {
        $this->assertSame('', DevanagariNumerals::fromAscii(''));
    }

    public function test_already_devanagari_input_is_idempotent(): void
    {
        $this->assertSame('२०८१', DevanagariNumerals::fromAscii('२०८१'));
    }
}
