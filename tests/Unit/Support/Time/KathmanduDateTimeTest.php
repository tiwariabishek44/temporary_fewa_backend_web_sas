<?php

namespace Tests\Unit\Support\Time;

use App\Support\Time\KathmanduDateTime;
use Carbon\Carbon;
use PHPUnit\Framework\TestCase;

class KathmanduDateTimeTest extends TestCase
{
    public function test_empty_input_returns_null(): void
    {
        $this->assertNull(KathmanduDateTime::fromInput(null));
        $this->assertNull(KathmanduDateTime::fromInput(''));
    }

    public function test_kathmandu_input_converts_to_utc_with_5h45m_offset(): void
    {
        // 14:00 Kathmandu == 08:15 UTC (NPT is UTC+5:45 and has no DST).
        $result = KathmanduDateTime::fromInput('2026-05-25T14:00');

        $this->assertInstanceOf(Carbon::class, $result);
        $this->assertSame('UTC', $result->getTimezone()->getName());
        $this->assertSame('2026-05-25 08:15:00', $result->format('Y-m-d H:i:s'));
    }

    public function test_seconds_are_zeroed(): void
    {
        // datetime-local inputs have no seconds; helper normalizes anyway so
        // any future second-bearing string still rounds cleanly.
        $result = KathmanduDateTime::fromInput('2026-05-25T14:00:37');

        $this->assertSame(0, $result->second);
    }

    public function test_roundtrip_preserves_kathmandu_wall_time(): void
    {
        $input = '2026-06-01T09:30';

        $stored = KathmanduDateTime::fromInput($input);

        // Re-format the stored UTC value back in Kathmandu and we should get
        // the same wall-clock string the admin originally typed.
        $displayed = $stored->copy()->setTimezone(KathmanduDateTime::TIMEZONE)->format('Y-m-d\TH:i');

        $this->assertSame($input, $displayed);
    }

    public function test_midnight_boundary(): void
    {
        // 00:00 Kathmandu == 18:15 UTC the previous day.
        $result = KathmanduDateTime::fromInput('2026-05-25T00:00');

        $this->assertSame('2026-05-24 18:15:00', $result->format('Y-m-d H:i:s'));
    }
}
