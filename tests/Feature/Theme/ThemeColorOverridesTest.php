<?php

namespace Tests\Feature\Theme;

use App\Models\ThemeSetting;
use App\Support\Theme\ColorPalette;
use App\Support\Theme\Theme;
use Illuminate\Support\Facades\Event;
use Stancl\Tenancy\Events\TenantCreated;
use Stancl\Tenancy\Events\TenantDeleted;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class ThemeColorOverridesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Event::fake([TenantCreated::class, TenantDeleted::class]);
        Theme::clear();
    }

    public function test_colors_merge_overrides_on_top_of_selected_palette(): void
    {
        Theme::selectPalette('ocean-blue');
        Theme::saveColorOverrides(['primary' => '#123456', 'surface' => '#abcdef']);

        $colors = Theme::colors();

        $this->assertSame('#123456', $colors['primary']);
        $this->assertSame('#abcdef', $colors['surface']);
        $this->assertSame(ColorPalette::colors('ocean-blue')['accent'], $colors['accent'], 'untouched token keeps palette value');
        $this->assertSame('#10B981', $colors['success'], 'status colors stay fixed');
    }

    public function test_invalid_or_disallowed_overrides_are_dropped(): void
    {
        Theme::selectPalette('ocean-blue');
        Theme::saveColorOverrides(['success' => '#000000', 'primary' => 'nope', 'accent' => '#0F0F0F']);

        $colors = Theme::colors();

        $this->assertSame('#10B981', $colors['success']);
        $this->assertSame(ColorPalette::colors('ocean-blue')['primary'], $colors['primary'], 'invalid hex ignored');
        $this->assertSame('#0F0F0F', $colors['accent']);
    }

    public function test_value_json_is_readable_via_theme_get(): void
    {
        ThemeSetting::updateOrCreate(['key' => 'theme.color_overrides'], ['value_json' => ['primary' => '#222222']]);
        Theme::clear();

        $this->assertSame(['primary' => '#222222'], Theme::colorOverrides());
    }
}
