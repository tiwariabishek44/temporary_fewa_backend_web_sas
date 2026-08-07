<?php

namespace Tests\Feature\Support;

use App\Support\Forms\DateFieldCalendarConfig;
use App\Support\Settings\Settings;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class DateFieldCalendarConfigSettingsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Settings::flushCache();
    }

    public function test_save_then_read_round_trips(): void
    {
        DateFieldCalendarConfig::save('bs', 'side_by_side');

        $c = DateFieldCalendarConfig::fromSettings();
        $this->assertSame('bs', $c->defaultCalendar);
        $this->assertSame('side_by_side', $c->bothRenderMode);
    }

    public function test_defaults_when_unset(): void
    {
        $c = DateFieldCalendarConfig::fromSettings();
        $this->assertSame('ad', $c->defaultCalendar);
        $this->assertSame('toggle', $c->bothRenderMode);
    }
}
