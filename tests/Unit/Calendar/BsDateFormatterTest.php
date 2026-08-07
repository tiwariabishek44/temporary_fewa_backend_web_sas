<?php

namespace Tests\Unit\Calendar;

use App\Support\Calendar\BsDateFormatter;
use PHPUnit\Framework\TestCase;

/**
 * BsDateFormatter::long() renders a BS date array as the long Nepali card form
 * "‹Devanagari year› ‹Nepali month name› ‹Devanagari day› गते". Pure helper —
 * no config, container or DB (month names are pinned in the class).
 */
class BsDateFormatterTest extends TestCase
{
    public function test_baishakh_first_matches_the_pinned_example(): void
    {
        // AD 2024-04-13 → BS 2081-01-01 (the Manager's pinned example).
        $this->assertSame(
            '२०८१ बैशाख १ गते',
            BsDateFormatter::long(['year' => 2081, 'month' => 1, 'day' => 1])
        );
    }

    public function test_suffix_can_be_omitted_for_join_dates(): void
    {
        // सदस्यता मिति (join date) drops the गते suffix.
        $this->assertSame(
            '२०८१ बैशाख १',
            BsDateFormatter::long(['year' => 2081, 'month' => 1, 'day' => 1], withSuffix: false)
        );
    }

    public function test_renders_asar_with_two_digit_day(): void
    {
        $this->assertSame(
            '२०८३ असार १७ गते',
            BsDateFormatter::long(['year' => 2083, 'month' => 3, 'day' => 17])
        );
    }

    public function test_renders_chaitra_the_last_month(): void
    {
        $this->assertSame(
            '२०८० चैत ३० गते',
            BsDateFormatter::long(['year' => 2080, 'month' => 12, 'day' => 30])
        );
    }

    public function test_all_twelve_month_names_are_devanagari(): void
    {
        $expected = [
            1 => 'बैशाख', 2 => 'जेठ', 3 => 'असार', 4 => 'साउन', 5 => 'भदौ', 6 => 'असोज',
            7 => 'कात्तिक', 8 => 'मंसिर', 9 => 'पुष', 10 => 'माघ', 11 => 'फागुन', 12 => 'चैत',
        ];

        foreach ($expected as $month => $name) {
            $this->assertStringContainsString(
                $name,
                BsDateFormatter::long(['year' => 2081, 'month' => $month, 'day' => 5])
            );
        }
    }

    public function test_slash_renders_zero_padded_devanagari_ymd(): void
    {
        // The NCDA card's समाप्ती मिति — compact YYYY/MM/DD, single-digit month/day
        // are zero-padded, all digits Devanagari, no month name.
        $this->assertSame(
            '२०८४/०१/०१',
            BsDateFormatter::slash(['year' => 2084, 'month' => 1, 'day' => 1])
        );
    }

    public function test_slash_keeps_two_digit_month_and_day(): void
    {
        $this->assertSame(
            '२०८१/१२/३०',
            BsDateFormatter::slash(['year' => 2081, 'month' => 12, 'day' => 30])
        );
    }
}
