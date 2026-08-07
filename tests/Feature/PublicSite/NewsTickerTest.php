<?php

namespace Tests\Feature\PublicSite;

use App\Models\AdminUser;
use App\Models\News;
use App\Models\Notice;
use App\Models\ThemeSetting;
use App\Services\PublicSite\TickerService;
use App\Support\Theme\Theme;
use App\View\Components\Public\NewsTicker;
use Illuminate\Support\Facades\Cache;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * Track B2 — News/Notices marquee ticker component.
 *
 * Verifies:
 *   1. Renders nothing when theme.marquee.enabled is false (or absent).
 *   2. Renders the strip with items when enabled.
 *   3. Applies background_hex / text_hex from settings.
 *   4. Each headline links to its detail page with a type prefix.
 *   5. Uses TickerService (both news and notices appear).
 */
class NewsTickerTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
        Theme::clear();
    }

    // -----------------------------------------------------------------------
    // Helpers
    // -----------------------------------------------------------------------

    private function setEnabled(bool $enabled): void
    {
        ThemeSetting::query()->updateOrCreate(
            ['key' => 'theme.marquee.enabled'],
            ['value_bool' => $enabled, 'value_string' => null, 'value_json' => null, 'value_int' => null]
        );
        Theme::clear();
    }

    private function setColors(string $bg, string $text): void
    {
        ThemeSetting::query()->updateOrCreate(
            ['key' => 'theme.marquee.background_hex'],
            ['value_string' => $bg, 'value_bool' => null, 'value_json' => null, 'value_int' => null]
        );
        ThemeSetting::query()->updateOrCreate(
            ['key' => 'theme.marquee.text_hex'],
            ['value_string' => $text, 'value_bool' => null, 'value_json' => null, 'value_int' => null]
        );
        Theme::clear();
    }

    // -----------------------------------------------------------------------
    // Disabled / absent
    // -----------------------------------------------------------------------

    public function test_renders_nothing_when_disabled(): void
    {
        $this->setEnabled(false);

        $component = new NewsTicker;
        $rendered = $component->render()->render();

        // Should be empty (no markup when disabled)
        $this->assertEmpty(trim($rendered));
    }

    public function test_renders_nothing_when_setting_absent(): void
    {
        ThemeSetting::query()->where('key', 'theme.marquee.enabled')->delete();
        Theme::clear();

        $component = new NewsTicker;
        $rendered = $component->render()->render();

        $this->assertEmpty(trim($rendered));
    }

    // -----------------------------------------------------------------------
    // Enabled — renders strip
    // -----------------------------------------------------------------------

    public function test_renders_strip_when_enabled(): void
    {
        $this->setEnabled(true);

        $adminUser = AdminUser::factory()->create();

        News::factory()->create([
            'publish_status' => 'published',
            'published_at' => now(),
            'title_en' => 'Breaking News Item',
            'slug' => 'breaking-news-item',
        ]);

        Notice::factory()->create([
            'publish_status' => 'published',
            'published_at' => now(),
            'created_by' => $adminUser->id,
            'title_en' => 'Important Notice',
        ]);

        $component = new NewsTicker;
        $rendered = $component->render()->render();

        $this->assertStringContainsString('Breaking News Item', $rendered);
        $this->assertStringContainsString('Important Notice', $rendered);
    }

    public function test_applies_background_and_text_hex_colors(): void
    {
        $this->setEnabled(true);
        $this->setColors('#FF0000', '#FFFF00');

        News::factory()->create([
            'publish_status' => 'published',
            'published_at' => now(),
            'title_en' => 'Color Test News',
            'slug' => 'color-test-news',
        ]);

        $component = new NewsTicker;
        $rendered = $component->render()->render();

        $this->assertStringContainsString('#FF0000', $rendered);
        $this->assertStringContainsString('#FFFF00', $rendered);
    }

    public function test_uses_default_colors_when_not_configured(): void
    {
        $this->setEnabled(true);
        ThemeSetting::query()->whereIn('key', [
            'theme.marquee.background_hex',
            'theme.marquee.text_hex',
        ])->delete();
        Theme::clear();

        News::factory()->create([
            'publish_status' => 'published',
            'published_at' => now(),
            'title_en' => 'Default Color News',
            'slug' => 'default-color-news',
        ]);

        $component = new NewsTicker;
        $rendered = $component->render()->render();

        // Default background: #C8102E, default text: #FFFFFF
        $this->assertStringContainsString('#C8102E', $rendered);
        $this->assertStringContainsString('#FFFFFF', $rendered);
    }

    public function test_renders_news_prefix_on_news_items(): void
    {
        $this->setEnabled(true);

        News::factory()->create([
            'publish_status' => 'published',
            'published_at' => now(),
            'title_en' => 'Test News Headline',
            'slug' => 'test-news-headline',
        ]);

        $component = new NewsTicker;
        $rendered = $component->render()->render();

        $this->assertStringContainsString('News', $rendered);
        $this->assertStringContainsString('Test News Headline', $rendered);
    }

    public function test_renders_notice_prefix_on_notice_items(): void
    {
        $this->setEnabled(true);

        $adminUser = AdminUser::factory()->create();

        Notice::factory()->create([
            'publish_status' => 'published',
            'published_at' => now(),
            'created_by' => $adminUser->id,
            'title_en' => 'Test Notice Headline',
        ]);

        $component = new NewsTicker;
        $rendered = $component->render()->render();

        $this->assertStringContainsString('Notice', $rendered);
        $this->assertStringContainsString('Test Notice Headline', $rendered);
    }

    public function test_each_headline_links_to_detail_page(): void
    {
        $this->setEnabled(true);

        News::factory()->create([
            'publish_status' => 'published',
            'published_at' => now(),
            'title_en' => 'Linked News',
            'slug' => 'linked-news',
        ]);

        $component = new NewsTicker;
        $rendered = $component->render()->render();

        $this->assertStringContainsString('linked-news', $rendered);
        $this->assertStringContainsString('href', $rendered);
    }

    public function test_render_view_data_includes_items_and_settings(): void
    {
        $this->setEnabled(true);
        $this->setColors('#C8102E', '#FFFFFF');

        $component = new NewsTicker;
        $view = $component->render();
        $data = $view->getData();

        $this->assertArrayHasKey('enabled', $data);
        $this->assertArrayHasKey('items', $data);
        $this->assertArrayHasKey('backgroundHex', $data);
        $this->assertArrayHasKey('textHex', $data);
        $this->assertTrue($data['enabled']);
        $this->assertEquals('#C8102E', $data['backgroundHex']);
        $this->assertEquals('#FFFFFF', $data['textHex']);
    }
}
