<?php

namespace Tests\Feature\Theme;

use App\Models\AppSetting;
use App\Support\Settings\Settings;
use App\Support\Theme\PageSectionLayout;
use App\Support\Theme\Theme;
use Illuminate\Support\Facades\Event;
use Stancl\Tenancy\Events\TenantCreated;
use Stancl\Tenancy\Events\TenantDeleted;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class PageSectionLayoutColorsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Event::fake([TenantCreated::class, TenantDeleted::class]);
        Settings::flushCache();
        Theme::clear();
    }

    public function test_no_overlay_yields_empty_colors_for_every_section(): void
    {
        foreach (PageSectionLayout::resolve('home') as $section) {
            $this->assertSame([], $section['colors'], "{$section['key']} should inherit");
        }
    }

    public function test_custom_section_colors_are_resolved(): void
    {
        AppSetting::updateValue('theme.sections.home', ['value_json' => [
            ['key' => 'banner', 'color_scheme' => 'custom', 'colors' => ['background' => '#0F172A', 'text' => '#FFFFFF']],
        ]]);
        Settings::flushCache();

        $byKey = collect(PageSectionLayout::resolve('home'))->keyBy('key');

        $this->assertSame(['text' => '#FFFFFF', 'background' => '#0F172A'], $byKey['banner']['colors']);
        $this->assertSame([], $byKey['welcome']['colors'], 'other sections still inherit');
    }
}
