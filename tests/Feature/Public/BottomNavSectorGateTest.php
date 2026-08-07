<?php

namespace Tests\Feature\Public;

use App\Models\AppSetting;
use App\Models\ModuleSector;
use App\Models\Sector;
use App\Models\Tenant;
use App\Models\TenantModule;
use App\Support\Settings\Settings;
use Database\Seeders\SectorSeeder;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Event;
use Stancl\Tenancy\Events\TenantCreated;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * Public app-style bottom nav must be SECTOR-aware, not just Route::has-aware.
 *
 * `events` is a specialty module (config default_install=false), so it is
 * subject to the sector gate. Even when installed, its tab must NOT appear in
 * the bottom nav unless it is also in the tenant's current sector — Route::has()
 * alone (the pre-fix predicate) was tenant-blind and kept showing it.
 *
 * Mirrors the tenant/sector setup of
 * tests/Unit/Support/Settings/IsModuleEnabledSectorGateTest.php.
 */
class BottomNavSectorGateTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenant;

    private Sector $sector;

    protected function setUp(): void
    {
        parent::setUp();
        Event::fake([TenantCreated::class]);

        if (! Sector::where('key', 'cooperative')->exists()) {
            (new SectorSeeder)->run();
        }

        $this->sector = Sector::where('key', 'cooperative')->firstOrFail();
        $this->tenant = Tenant::create([
            'id' => 'bottomnav-gate',
            'name' => 'Bottom Nav Gate',
            'slug' => 'bottomnav-gate',
            'admin_email' => 'a@b.com',
            'admin_name' => 'A',
            'sector_id' => $this->sector->id,
            'status' => 'active',
        ]);
        $this->tenant->setInternal('db_name', config('database.connections.mysql.database'));
        $this->tenant->save();

        tenancy()->initialize($this->tenant);

        // Shared tenant-DB rows survive between tests in this suite; clear the
        // keys we touch and the module_sector row so each test is independent.
        // (The cms_pages mirror is also cleared so the disabled-cms_pages edge
        // case can't leak into the other tests.)
        AppSetting::query()->whereIn('key', ['modules.events', 'modules.cms_pages'])->delete();
        TenantModule::query()->where('tenant_id', $this->tenant->id)
            ->whereIn('module_key', ['events', 'cms_pages'])->delete();
        ModuleSector::query()->where('sector_id', $this->sector->id)
            ->where('module_key', 'events')->delete();

        Settings::flushCache();
    }

    protected function tearDown(): void
    {
        if (tenancy()->initialized) {
            tenancy()->end();
        }
        parent::tearDown();
    }

    private function installEvents(): void
    {
        TenantModule::query()->updateOrCreate(
            ['tenant_id' => $this->tenant->id, 'module_key' => 'events'],
            ['is_installed' => true, 'installed_at' => now()],
        );
        Settings::flushCache();
    }

    private function addEventsToSector(): void
    {
        ModuleSector::create([
            'sector_id' => $this->sector->id,
            'module_key' => 'events',
            'override_default_install' => null,
            'sort_order' => 0,
        ]);
    }

    private function renderBottomNav(): string
    {
        return Blade::render('<x-public.mobile-bottom-nav />');
    }

    public function test_events_tab_absent_when_installed_but_out_of_sector(): void
    {
        // Guard: the route is registered (tenant routes are global), so a naive
        // Route::has() check would (wrongly) keep the tab.
        $this->assertTrue(
            \Illuminate\Support\Facades\Route::has('public.events'),
            'guard: public.events must be registered for this test to mean anything',
        );

        $this->installEvents();
        // deliberately NOT added to the sector

        $this->assertFalse(
            Settings::isModuleEnabled('events'),
            'guard: events must be sector-gated off for this tenant',
        );

        $html = $this->renderBottomNav();
        $eventsUrl = route('public.events');

        $this->assertStringNotContainsString(
            'href="'.e($eventsUrl).'"',
            $html,
            'out-of-sector events tab must NOT appear in the bottom nav',
        );
    }

    public function test_events_tab_present_when_installed_and_in_sector(): void
    {
        $this->installEvents();
        $this->addEventsToSector();

        $this->assertTrue(
            Settings::isModuleEnabled('events'),
            'guard: events must be enabled (installed + in-sector) for this tenant',
        );

        $html = $this->renderBottomNav();
        $eventsUrl = route('public.events');

        $this->assertStringContainsString(
            'href="'.e($eventsUrl).'"',
            $html,
            'in-sector events tab must appear in the bottom nav',
        );
    }

    public function test_home_tab_always_present_regardless_of_modules(): void
    {
        // public.home has no module gate (routeModule => null), so it must
        // survive the new sector-aware predicate unconditionally.
        $this->installEvents(); // events off (out of sector) — home still shows

        $html = $this->renderBottomNav();

        $this->assertStringContainsString(
            'href="'.e(route('public.home')).'"',
            $html,
            'home tab must always be present (no module gate)',
        );
    }

    public function test_no_contact_tab_leaks_via_fallback_when_cms_pages_disabled(): void
    {
        // Edge case (BLOCKER fix): public.contact lives inside the
        // module:cms_pages route group, so with cms_pages OFF its destination
        // 404s. The bottom-nav fallback/top-up chain (notices→downloads→about→
        // contact) must NOT surface a Contact tab in that state — every fallback
        // is cms_pages-gated (notices/about/contact) or downloads-gated, all off
        // here, so the predicate must reject contact.
        //
        // cms_pages is a CORE module (sector-exempt), so the ONLY lever to
        // disable it is the install mirror.
        AppSetting::query()->updateOrCreate(
            ['key' => 'modules.cms_pages'],
            ['value_bool' => false],
        );
        Settings::flushCache();

        $this->assertFalse(
            Settings::isModuleEnabled('cms_pages'),
            'guard: cms_pages must be disabled for this edge case',
        );
        $this->assertTrue(
            \Illuminate\Support\Facades\Route::has('public.contact'),
            'guard: public.contact is still registered (route group is global) — Route::has alone would leak it',
        );

        $html = $this->renderBottomNav();

        $this->assertStringNotContainsString(
            'href="'.e(route('public.contact')).'"',
            $html,
            'a Contact tab must NOT leak via the fallback chain when cms_pages is off (it would 404)',
        );

        // Home (no gate) still renders — the bar never collapses to nothing.
        $this->assertStringContainsString(
            'href="'.e(route('public.home')).'"',
            $html,
            'home tab must remain even with cms_pages off',
        );
    }
}
