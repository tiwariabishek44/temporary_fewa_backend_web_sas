<?php

namespace Tests\Feature\PublicSite;

use App\Models\AppSetting;
use App\Support\Settings\Settings;
use App\Support\Theme\PageSectionLayout;
use Illuminate\Support\Facades\Event;
use Stancl\Tenancy\Events\TenantCreated;
use Stancl\Tenancy\Events\TenantDeleted;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * Wave 0 — PageSectionLayout resolver.
 *
 * The resolver merges the code-defined canonical section manifest with the
 * per-tenant stored overlay (theme.sections.<page>) into an ordered, visible,
 * variant-tagged list. The default-preservation invariant guarantees that with
 * no stored config the home page renders exactly as today.
 */
class PageSectionLayoutTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Event::fake([TenantCreated::class, TenantDeleted::class]);
        Settings::flushCache();
    }

    private function seedSections(string $page, array $overlay): void
    {
        AppSetting::updateValue("theme.sections.{$page}", ['value_json' => $overlay]);
        Settings::flushCache();
    }

    public function test_resolve_with_no_config_returns_canonical_sections_in_order_all_default(): void
    {
        $sections = PageSectionLayout::resolve('home');

        $keys = array_column($sections, 'key');

        $this->assertSame([
            'banner', 'welcome', 'who_we_are', 'vision', 'president',
            'network', 'news_grid', 'associates', 'mobile_app', 'stats',
        ], $keys);

        foreach ($sections as $section) {
            // welcome's canonical default is the gold banner-gold variant; all others default to 'default'.
            $expected = $section['key'] === 'welcome' ? 'banner-gold' : 'default';
            $this->assertSame($expected, $section['variant'], "Section {$section['key']} should default to '{$expected}' variant");
        }
    }

    public function test_hidden_section_is_excluded_from_resolved_list(): void
    {
        $this->seedSections('home', [
            ['key' => 'vision', 'visible' => false],
        ]);

        $keys = array_column(PageSectionLayout::resolve('home'), 'key');

        $this->assertNotContains('vision', $keys);
        // Everything else still present and in canonical order.
        $this->assertSame([
            'banner', 'welcome', 'who_we_are', 'president',
            'network', 'news_grid', 'associates', 'mobile_app', 'stats',
        ], $keys);
    }

    public function test_order_overrides_reposition_sections(): void
    {
        // Move president (canonical order 4) ahead of who_we_are (canonical order 2).
        $this->seedSections('home', [
            ['key' => 'president', 'order' => 1],
        ]);

        $keys = array_column(PageSectionLayout::resolve('home'), 'key');

        $presidentPos = array_search('president', $keys, true);
        $whoPos = array_search('who_we_are', $keys, true);

        $this->assertLessThan($whoPos, $presidentPos, 'president should now precede who_we_are');
    }

    public function test_variant_override_is_applied_when_allowed(): void
    {
        $this->seedSections('home', [
            ['key' => 'who_we_are', 'variant' => 'image-left'],
        ]);

        $sections = collect(PageSectionLayout::resolve('home'))->keyBy('key');

        $this->assertSame('image-left', $sections['who_we_are']['variant']);
    }

    public function test_invalid_variant_is_coerced_to_default(): void
    {
        $this->seedSections('home', [
            ['key' => 'who_we_are', 'variant' => 'does-not-exist'],
        ]);

        $sections = collect(PageSectionLayout::resolve('home'))->keyBy('key');

        $this->assertSame('default', $sections['who_we_are']['variant']);
    }

    public function test_unknown_keys_are_ignored_and_missing_keys_fall_back_to_canonical(): void
    {
        // Overlay only mentions one real key plus a bogus one; everything else
        // must still appear with canonical defaults (cannot be suppressed by a stale overlay).
        $this->seedSections('home', [
            ['key' => 'ghost_section', 'visible' => true, 'order' => 0, 'variant' => 'whatever'],
            ['key' => 'banner', 'variant' => 'split'],
        ]);

        $sections = collect(PageSectionLayout::resolve('home'))->keyBy('key');

        $this->assertArrayNotHasKey('ghost_section', $sections->all());
        $this->assertCount(10, $sections, 'all canonical sections remain present');
        $this->assertSame('split', $sections['banner']['variant']);
        $this->assertSame('default', $sections['vision']['variant'], 'unmentioned section keeps canonical default');
    }
}
