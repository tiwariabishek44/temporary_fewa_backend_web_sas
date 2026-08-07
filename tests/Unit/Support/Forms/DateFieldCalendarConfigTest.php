<?php

namespace Tests\Unit\Support\Forms;

use App\Support\Forms\DateFieldCalendarConfig;
use PHPUnit\Framework\TestCase;

class DateFieldCalendarConfigTest extends TestCase
{
    public function test_coerces_invalid_to_defaults(): void
    {
        $c = DateFieldCalendarConfig::coerce('xx', 'weird');
        $this->assertSame('ad', $c->defaultCalendar);
        $this->assertSame('toggle', $c->bothRenderMode);
    }

    public function test_keeps_valid_values(): void
    {
        $c = DateFieldCalendarConfig::coerce('bs', 'side_by_side');
        $this->assertSame('bs', $c->defaultCalendar);
        $this->assertSame('side_by_side', $c->bothRenderMode);
    }
}
