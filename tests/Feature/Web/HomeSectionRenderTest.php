<?php

namespace Tests\Feature\Web;

use App\Models\AppSetting;
use App\Models\Associate;
use App\Models\AssociateType;
use App\Support\Content\HomePageRepository;
use App\Support\Settings\Settings;
use App\Support\Theme\PageSectionLayout;
use Illuminate\Support\Facades\Event;
use Stancl\Tenancy\Events\TenantCreated;
use Stancl\Tenancy\Events\TenantDeleted;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * Wave 0 — public home renders through the section layout engine.
 *
 * The tenant home route requires tenant-domain context that isn't available in
 * local feature tests, so we render the view directly the same way
 * PublicHomeController does, driving section order/visibility/variant through
 * PageSectionLayout::resolve('home') (which reads the seeded per-tenant overlay).
 *
 * Section markers that render regardless of CMS data:
 *   - welcome   → "Welcome To"  (banner-gold default eyebrow)
 *   - president → "Message From The President"
 *   - news_grid → "News &amp; Information"
 * Canonical order is welcome (#2) < president (#5) < news_grid (#6).
 */
class HomeSectionRenderTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Event::fake([TenantCreated::class, TenantDeleted::class]);
        Settings::flushCache();
        app()->setLocale('en');
    }

    private function seedSections(array $overlay): void
    {
        AppSetting::updateValue('theme.sections.home', ['value_json' => $overlay]);
        Settings::flushCache();
    }

    private function renderHome(): string
    {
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

    private function positionOf(string $html, string $needle): int
    {
        $pos = strpos($html, $needle);
        $this->assertNotFalse($pos, "Expected to find '{$needle}' in rendered home page");

        return $pos;
    }

    public function test_default_render_keeps_canonical_section_order(): void
    {
        $html = $this->renderHome();

        $welcome = $this->positionOf($html, 'Welcome To');
        $president = $this->positionOf($html, 'Message From The President');
        $newsGrid = $this->positionOf($html, 'News &amp; Information');

        $this->assertLessThan($president, $welcome, 'welcome should precede president');
        $this->assertLessThan($newsGrid, $president, 'president should precede news_grid');
    }

    public function test_hidden_section_is_not_rendered(): void
    {
        $this->seedSections([
            ['key' => 'president', 'visible' => false],
        ]);

        $html = $this->renderHome();

        $this->assertStringNotContainsString('Message From The President', $html);
        $this->assertStringContainsString('Welcome To', $html);
        $this->assertStringContainsString('News &amp; Information', $html);
    }

    public function test_reordering_changes_render_order(): void
    {
        // Push news_grid to the very top.
        $this->seedSections([
            ['key' => 'news_grid', 'order' => -1],
        ]);

        $html = $this->renderHome();

        $newsGrid = $this->positionOf($html, 'News &amp; Information');
        $welcome = $this->positionOf($html, 'Welcome To');

        $this->assertLessThan($welcome, $newsGrid, 'news_grid should now precede welcome');
    }

    public function test_forweb_fallback_sources_home_section_associates_without_homepage_row(): void
    {
        // No HomePage record exists in this suite's setUp, so forWeb() takes the
        // hardcoded fallback path. A tenant with associates configured but no
        // home_pages row must still surface its home-section logos.
        $type = AssociateType::factory()->placement('home_section')->create();
        Associate::factory()->for($type, 'associateType')->create([
            'name_en' => 'Fallback Partner Co',
            'logo_path' => 'logos/fallback.png',
        ]);

        // Confirm the fallback branch is the one under test (no home_pages row).
        $this->assertDatabaseCount('home_pages', 0);

        $payload = HomePageRepository::forWeb('en');

        $items = $payload['associates']['items'] ?? [];
        $this->assertNotEmpty($items, 'forWeb fallback should source home_section associates');
        $this->assertSame('Fallback Partner Co', $items[0]['name']);
    }
}
