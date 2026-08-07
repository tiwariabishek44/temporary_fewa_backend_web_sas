<?php

namespace Tests\Unit\Sdui;

use App\Services\Sdui\SduiVersionGate;
use Tests\TestCase;

class SduiVersionGateTest extends TestCase
{
    public function test_filters_widgets_below_floor_and_allows_unmapped(): void
    {
        config(['sdui.widgets' => ['fancy_widget' => '2.0.0'], 'sdui.nav' => ['shop' => '2.0.0']]);
        $gate = new SduiVersionGate;

        $this->assertFalse($gate->widgetAllowed('fancy_widget', '1.5.0'));
        $this->assertTrue($gate->widgetAllowed('fancy_widget', '2.0.0'));
        $this->assertTrue($gate->widgetAllowed('unknown_widget', '1.0.0')); // unmapped → 1.0.0 floor
        $this->assertFalse($gate->navAllowed('shop', '1.9.0'));
    }
}
