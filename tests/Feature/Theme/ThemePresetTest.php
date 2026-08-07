<?php

namespace Tests\Feature\Theme;

use App\Support\Theme\ColorPalette;
use App\Support\Theme\PageSectionLayout;
use App\Support\Theme\Theme;
use App\Support\Theme\ThemePreset;
use Illuminate\Support\Facades\Event;
use Stancl\Tenancy\Events\TenantCreated;
use Stancl\Tenancy\Events\TenantDeleted;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * Wave 2 — theme presets. A preset is a named bundle: a palette + a sparse map
 * of per-section variant overrides, expanded against the home_sections manifest.
 */
class ThemePresetTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Event::fake([TenantCreated::class, TenantDeleted::class]);
        Theme::clear();
    }

    public function test_all_returns_configured_presets(): void
    {
        $presets = ThemePreset::all();

        $this->assertGreaterThanOrEqual(5, count($presets));

        foreach ($presets as $slug => $preset) {
            $this->assertArrayHasKey('label', $preset, "Preset {$slug} needs a label");
            $this->assertArrayHasKey('palette', $preset, "Preset {$slug} needs a palette");
        }
    }

    public function test_every_preset_references_valid_palette_and_variants(): void
    {
        $manifest = config('home_sections.home');

        foreach (ThemePreset::all() as $slug => $preset) {
            $this->assertNotNull(
                ColorPalette::get($preset['palette']),
                "Preset {$slug} references unknown palette '{$preset['palette']}'"
            );

            foreach (($preset['variants'] ?? []) as $key => $variant) {
                $this->assertArrayHasKey($key, $manifest, "Preset {$slug} references unknown section '{$key}'");
                $this->assertContains(
                    $variant,
                    $manifest[$key],
                    "Preset {$slug} sets {$key} to invalid variant '{$variant}'"
                );
            }
        }
    }

    public function test_sections_for_builds_full_ordered_list_with_overrides(): void
    {
        $sections = ThemePreset::sectionsFor('showcase', 'home');

        $manifestKeys = array_keys(config('home_sections.home'));
        $this->assertSame($manifestKeys, array_column($sections, 'key'), 'all sections present, in manifest order');

        foreach ($sections as $section) {
            $this->assertArrayHasKey('visible', $section);
            $this->assertArrayHasKey('order', $section);
            $this->assertArrayHasKey('variant', $section);
        }
    }

    public function test_apply_persists_palette_and_sections_and_resolver_reflects_it(): void
    {
        $applied = ThemePreset::apply('showcase');
        $this->assertTrue($applied);

        $preset = ThemePreset::get('showcase');
        $this->assertSame($preset['palette'], Theme::selectedPalette());

        $resolved = collect(PageSectionLayout::resolve('home'))->keyBy('key');
        foreach (($preset['variants'] ?? []) as $key => $variant) {
            // A variant override only shows in resolve() output if the section is visible.
            $this->assertSame($variant, $resolved[$key]['variant'], "resolver should reflect preset variant for {$key}");
        }
    }

    public function test_apply_unknown_preset_is_noop_and_returns_false(): void
    {
        $this->assertFalse(ThemePreset::apply('does-not-exist'));
    }
}
