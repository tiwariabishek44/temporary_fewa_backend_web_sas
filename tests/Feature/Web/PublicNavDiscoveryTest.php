<?php

namespace Tests\Feature\Web;

use App\Models\AppSetting;
use App\Support\Settings\Settings;
use App\Support\Theme\Theme;
use App\View\Components\Public\Navigation;
use Illuminate\Support\Facades\Cache;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * Verifies that the Business Directory, Professionals, and Recalls links are
 * surfaced in the public navigation and gated by their owning modules.
 *
 * Deviation from the plan: the plan's draft test issued `$this->get('/')` and
 * asserted against the rendered page. That does not work in the test harness —
 * `public.home` (`/`) lives in `routes/tenant-web.php` and is only reachable on
 * a resolved tenant domain; a plain `$this->get('/')` hits the central SaaS
 * marketing landing page, which does not render the `Public\Navigation`
 * component at all. (The pre-existing `PublicNavigationTest`, which the plan
 * cited as the harness, fails the same way on a clean database.)
 *
 * Instead this test renders the `Public\Navigation` view component directly —
 * the actual unit of change — and inspects its output. Module state is driven
 * by writing `app_settings.modules.*` rows on the default connection, which is
 * exactly what `Settings::enabledModules()` reads. No tenant context / no
 * `$tenant->run()` is needed, which also sidesteps the connection-leak and
 * lock-wait issues that `$tenant->run()` causes inside a test transaction.
 */
class PublicNavDiscoveryTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        Settings::flushCache();
        Theme::clear();
        AppSetting::query()->updateOrCreate(['key' => 'org.name_en'], ['value_string' => 'Fewa OMS']);
    }

    private function setModules(array $state): void
    {
        foreach ($state as $key => $enabled) {
            AppSetting::query()->updateOrCreate(
                ['key' => "modules.{$key}"],
                ['value_bool' => $enabled],
            );
        }
        Settings::flushCache();
    }

    private function renderNavigation(): string
    {
        return app(Navigation::class)->render()->render();
    }

    public function test_nav_shows_directory_links_when_modules_enabled(): void
    {
        $this->setModules([
            'cms_pages' => true,
            'business_directory' => true,
            'professionals' => true,
            'recall_reporting' => true,
        ]);

        $html = $this->renderNavigation();

        $this->assertStringContainsString(__('nav.public.business_directory'), $html);
        $this->assertStringContainsString(__('nav.public.professionals'), $html);
        $this->assertStringContainsString(__('nav.public.recalls'), $html);
    }

    public function test_nav_hides_directory_links_when_modules_disabled(): void
    {
        $this->setModules([
            'cms_pages' => true,
            'business_directory' => false,
            'professionals' => false,
            'recall_reporting' => false,
        ]);

        $html = $this->renderNavigation();

        $this->assertStringNotContainsString(__('nav.public.business_directory'), $html);
        $this->assertStringNotContainsString(__('nav.public.professionals'), $html);
        $this->assertStringNotContainsString(__('nav.public.recalls'), $html);
    }
}
