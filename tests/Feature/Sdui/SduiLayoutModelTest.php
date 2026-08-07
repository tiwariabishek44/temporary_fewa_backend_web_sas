<?php

namespace Tests\Feature\Sdui;

use App\Models\SduiLayout;
use App\Models\SduiLayoutNav;
use App\Models\SduiLayoutSection;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class SduiLayoutModelTest extends TestCase
{
    use RefreshDatabase;

    public function test_layout_has_ordered_nav_and_sections(): void
    {
        $layout = SduiLayout::create(['key' => 'federation', 'name' => 'Federation', 'status' => 'published', 'version' => 1]);

        SduiLayoutNav::create(['layout_id' => $layout->id, 'tab_id' => 'you', 'label' => 'You', 'position' => 2]);
        SduiLayoutNav::create(['layout_id' => $layout->id, 'tab_id' => 'home', 'label' => 'Home', 'position' => 1]);

        SduiLayoutSection::create(['layout_id' => $layout->id, 'surface' => 'home', 'widget_tag' => 'shortcuts', 'config' => ['per_row' => 3], 'position' => 2]);
        SduiLayoutSection::create(['layout_id' => $layout->id, 'surface' => 'home', 'widget_tag' => 'hero_banner', 'config' => ['title' => 'Hi'], 'position' => 1]);

        $fresh = SduiLayout::where('key', 'federation')->first();

        $this->assertSame(['home', 'you'], $fresh->navItems->pluck('tab_id')->all());
        $this->assertSame(['hero_banner', 'shortcuts'], $fresh->sections->pluck('widget_tag')->all());
        $this->assertSame(['title' => 'Hi'], $fresh->sections->first()->config);
    }
}
