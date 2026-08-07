<?php

namespace Tests\Feature\PublicSite;

use App\Models\ThemeSetting;
use App\Support\Settings\Settings;
use App\Support\Theme\Theme;
use App\View\Components\Public\Navigation;
use Illuminate\Support\Facades\Cache;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * Track B2 — Navbar variant selection.
 *
 * Asserts that the Navigation component selects the correct partial Blade view
 * based on the `theme.navbar_variant` ThemeSetting key, and defaults to classic.
 */
class NavbarVariantTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
        Theme::clear();
        Settings::flushCache();
    }

    private function setVariant(string $variant): void
    {
        ThemeSetting::query()->updateOrCreate(
            ['key' => 'theme.navbar_variant'],
            ['value_string' => $variant, 'value_bool' => null, 'value_json' => null, 'value_int' => null]
        );
        Theme::clear();
    }

    // -----------------------------------------------------------------------
    // Default (no setting stored)
    // -----------------------------------------------------------------------

    public function test_default_variant_is_classic(): void
    {
        ThemeSetting::query()->where('key', 'theme.navbar_variant')->delete();
        Theme::clear();

        $nav = new Navigation;
        $view = $nav->render();

        $this->assertStringContainsString('navigation-classic', $view->getName());
    }

    // -----------------------------------------------------------------------
    // Explicit variants
    // -----------------------------------------------------------------------

    public function test_classic_variant_renders_classic_partial(): void
    {
        $this->setVariant('classic');

        $nav = new Navigation;
        $view = $nav->render();

        $this->assertStringContainsString('navigation-classic', $view->getName());
    }

    public function test_centered_variant_renders_centered_partial(): void
    {
        $this->setVariant('centered');

        $nav = new Navigation;
        $view = $nav->render();

        $this->assertStringContainsString('navigation-centered', $view->getName());
    }

    public function test_compact_variant_renders_compact_partial(): void
    {
        $this->setVariant('compact');

        $nav = new Navigation;
        $view = $nav->render();

        $this->assertStringContainsString('navigation-compact', $view->getName());
    }

    public function test_dda_variant_renders_dda_partial(): void
    {
        $this->setVariant('dda');

        $nav = new Navigation;
        $view = $nav->render();

        $this->assertStringContainsString('navigation-dda', $view->getName());
    }

    /**
     * 'dda' must be a SELECTABLE entry in the catalog, not merely a partial on
     * disk: Navigation::resolveVariant() and TenantDetail::selectMenuVariant()
     * both validate against config('menu_variants'), so a missing catalog entry
     * would silently fall the tenant back to classic.
     */
    public function test_dda_variant_is_registered_in_the_catalog(): void
    {
        $this->assertArrayHasKey('dda', config('menu_variants'));
    }

    // -----------------------------------------------------------------------
    // Unknown/invalid value falls back to classic
    // -----------------------------------------------------------------------

    public function test_unknown_variant_falls_back_to_classic(): void
    {
        $this->setVariant('nonexistent');

        $nav = new Navigation;
        $view = $nav->render();

        $this->assertStringContainsString('navigation-classic', $view->getName());
    }

    // -----------------------------------------------------------------------
    // All variants pass navLinks to the view
    // -----------------------------------------------------------------------

    public function test_all_variants_receive_nav_links(): void
    {
        foreach (['classic', 'centered', 'compact', 'dda'] as $variant) {
            $this->setVariant($variant);

            $nav = new Navigation;
            $view = $nav->render();
            $data = $view->getData();

            $this->assertArrayHasKey('navLinks', $data, "navLinks missing for variant: {$variant}");
            $this->assertIsArray($data['navLinks'], "navLinks must be array for variant: {$variant}");
        }
    }
}
