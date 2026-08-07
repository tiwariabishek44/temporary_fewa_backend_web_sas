<?php

namespace Tests\Unit\Support;

use App\Support\Calendar\AdBsConverter;
use Carbon\Carbon;
use Tests\TestCase;

class AdBsConverterTest extends TestCase
{
    public function test_can_convert_ad_to_bs(): void
    {
        $converter = AdBsConverter::make();
        $date = Carbon::create(2023, 4, 14);

        $bs = $converter->toBsDate($date);

        $this->assertSame(2080, $bs['year']);
        $this->assertSame(1, $bs['month']);
        $this->assertSame(1, $bs['day']);
    }

    public function test_can_convert_bs_to_ad(): void
    {
        $converter = AdBsConverter::make();

        $ad = $converter->toAdDate(2080, 1, 1);

        $this->assertInstanceOf(Carbon::class, $ad);
        $this->assertTrue($ad->isSameDay(Carbon::create(2023, 4, 14)));
    }
}
