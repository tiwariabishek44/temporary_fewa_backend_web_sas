<?php

namespace Tests\Feature\Web;

use App\Models\AppSetting;
use App\Support\Content\HomePageRepository;
use App\Support\Settings\Settings;
use App\Support\Theme\PageSectionLayout;
use Illuminate\Support\Facades\Event;
use Stancl\Tenancy\Events\TenantCreated;
use Stancl\Tenancy\Events\TenantDeleted;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * A freshly-provisioned tenant with NO content must still render the public
 * home page. Every news_grid variant must survive the fully-empty payload
 * (no HomePage row, no news, notices, downloads, press releases or events).
 */
class HomeNewsGridEmptyStateTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Event::fake([TenantCreated::class, TenantDeleted::class]);
        Settings::flushCache();
        app()->setLocale('en');
    }

    private function renderNewsGridVariant(string $variant): string
    {
        AppSetting::updateValue('theme.sections.home', [
            'value_json' => [
                ['key' => 'news_grid', 'variant' => $variant, 'visible' => true, 'order' => 0],
            ],
        ]);
        Settings::flushCache();

        // Mirror exactly what PublicHomeController passes for an empty tenant.
        return view('public.home', [
            'home' => HomePageRepository::forWeb('en'),
            'locale' => 'en',
            'latestDownloads' => [],
            'latestPressReleases' => [],
            'latestNotices' => [],
            'upcomingEvents' => [],
            'sections' => PageSectionLayout::resolve('home'),
        ])->render();
    }

    public function test_every_news_grid_variant_renders_with_empty_content(): void
    {
        foreach (config('home_sections.home.news_grid') as $variant) {
            try {
                $html = $this->renderNewsGridVariant($variant);
            } catch (\Throwable $e) {
                $this->fail("news_grid/{$variant} threw on empty content: ".$e->getMessage());
            }

            $this->assertMatchesRegularExpression(
                '/<section[^>]*data-section="news_grid"[^>]*>/',
                $html,
                "news_grid/{$variant} did not render its section on empty content"
            );
        }
    }
}
