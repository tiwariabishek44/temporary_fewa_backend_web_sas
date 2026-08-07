<?php

namespace Tests\Unit\Support\Settings;

use App\Models\AppSetting;
use App\Models\ModuleSector;
use App\Models\Sector;
use App\Models\Tenant;
use App\Models\TenantModule;
use App\Support\Settings\Settings;
use Database\Seeders\SectorSeeder;
use Illuminate\Support\Facades\Event;
use Stancl\Tenancy\Events\TenantCreated;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * Sector-authoritative module enablement (2026-06-19 fix).
 *
 * A SPECIALTY module (config default_install=false) is enabled for a tenant
 * ONLY IF it is installed AND its key is in the tenant's current sector
 * (module_sector pivot). CORE modules (default_install=true) are exempt from
 * the sector gate — they are foundational and auto-installed everywhere.
 *
 * Central/no-tenant context is never sector-gated.
 */
class IsModuleEnabledSectorGateTest extends TestCase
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
            'id' => 'sector-gate',
            'name' => 'Sector Gate',
            'slug' => 'sector-gate',
            'admin_email' => 'a@b.com',
            'admin_name' => 'A',
            'sector_id' => $this->sector->id,
            'status' => 'active',
        ]);
        $this->tenant->setInternal('db_name', config('database.connections.mysql.database'));
        $this->tenant->save();

        tenancy()->initialize($this->tenant);

        // Tenant DB rows survive between tests in this suite (the tenant
        // connection isn't wrapped by the refresh-database transaction), so
        // clear every key we touch up-front to keep tests independent.
        AppSetting::query()->whereIn('key', [
            'modules.press_releases', 'modules.cms_pages', 'modules.professionals',
        ])->delete();
        TenantModule::query()->where('tenant_id', $this->tenant->id)
            ->whereIn('module_key', ['press_releases', 'cms_pages', 'professionals'])
            ->delete();

        Settings::flushCache();
    }

    protected function tearDown(): void
    {
        if (tenancy()->initialized) {
            tenancy()->end();
        }
        parent::tearDown();
    }

    private function installInTenant(string $module): void
    {
        TenantModule::query()->updateOrCreate(
            ['tenant_id' => $this->tenant->id, 'module_key' => $module],
            ['is_installed' => true, 'installed_at' => now()]
        );
        Settings::flushCache();
    }

    private function addToSector(string $module): void
    {
        ModuleSector::create([
            'sector_id' => $this->sector->id,
            'module_key' => $module,
            'override_default_install' => null,
            'sort_order' => 0,
        ]);
    }

    public function test_specialty_module_installed_and_in_sector_is_enabled(): void
    {
        $this->installInTenant('press_releases');
        $this->addToSector('press_releases');

        $this->assertTrue(
            Settings::isModuleEnabled('press_releases'),
            'installed + in-sector specialty module must be enabled'
        );
    }

    public function test_specialty_module_installed_but_out_of_sector_is_disabled(): void
    {
        // THE FIX: this fails on the un-fixed (sector-blind) code, which
        // returns true purely on the install flag.
        $this->installInTenant('press_releases');
        // deliberately NOT added to the sector

        $this->assertFalse(
            Settings::isModuleEnabled('press_releases'),
            'installed-but-out-of-sector specialty module must be hidden'
        );
    }

    public function test_specialty_module_not_installed_is_disabled(): void
    {
        $this->addToSector('press_releases'); // in sector but never installed
        Settings::flushCache();

        $this->assertFalse(
            Settings::isModuleEnabled('press_releases'),
            'a module that is in the sector but not installed must stay off'
        );
    }

    public function test_core_module_out_of_sector_is_still_enabled(): void
    {
        // cms_pages is default_install=true (foundational). Even with no
        // module_sector row for the tenant's sector it must remain enabled —
        // the sector gate only applies to specialty modules.
        $this->installInTenant('cms_pages');
        // deliberately NOT added to the sector

        $this->assertFalse(
            $this->sector->fresh()->allowsModule('cms_pages'),
            'guard: cms_pages must NOT be in the sector for this test to mean anything'
        );
        $this->assertTrue(
            Settings::isModuleEnabled('cms_pages'),
            'core (default_install=true) module is exempt from the sector gate'
        );
    }

    public function test_central_context_is_not_sector_gated(): void
    {
        // End tenancy → central/superadmin context. With no tenant there is no
        // sector to gate against; enablement falls back to installed-state only.
        tenancy()->end();
        Settings::flushCache();

        // press_releases default_install=false and there is no app_settings
        // row and no tenant → installed-state is false → disabled (fail-closed),
        // but NOT because of sector gating.
        $this->assertFalse(Settings::isModuleEnabled('press_releases'));

        // A core module with default_install=true stays enabled centrally.
        $this->assertTrue(Settings::isModuleEnabled('cms_pages'));

        // Re-initialise so tearDown's tenancy()->end() is symmetric.
        tenancy()->initialize($this->tenant);
    }

    public function test_enabled_modules_omits_installed_but_out_of_sector_specialty_module(): void
    {
        $this->installInTenant('press_releases'); // installed but not in sector

        $modules = Settings::enabledModules();

        $this->assertArrayHasKey('press_releases', $modules);
        $this->assertFalse(
            $modules['press_releases'],
            'enabledModules() must not advertise an out-of-sector specialty module as enabled'
        );
    }

    public function test_enabled_modules_includes_installed_in_sector_specialty_module(): void
    {
        $this->installInTenant('press_releases');
        $this->addToSector('press_releases');

        $modules = Settings::enabledModules();

        $this->assertTrue($modules['press_releases']);
    }

    public function test_professionals_default_install_flip_hides_it_for_tenant_without_row(): void
    {
        // Regression for the config flip: professionals is now
        // default_install=false. A tenant with NO professionals tenant_module
        // row whose sector lacks professionals must report it disabled —
        // previously default_install=true silently surfaced it everywhere.
        $this->assertFalse(
            $this->sector->fresh()->allowsModule('professionals'),
            'guard: cooperative sector must not include professionals'
        );

        $this->assertFalse(
            Settings::isModuleEnabled('professionals'),
            'professionals must be off for a tenant with no row + no sector membership'
        );
    }

    public function test_tenant_with_no_sector_is_not_blacked_out(): void
    {
        // Defensive null-sector guard: a tenant whose sector relation is null
        // (misconfigured/legacy/provisioned-before-backfill) must NOT have all
        // specialty modules silently hidden — that would be a total blackout.
        // Such a tenant falls back to install-state only, matching central
        // context. Zero such tenants exist on prod today; this guards the
        // future failure mode.
        tenancy()->end();

        $noSector = Tenant::create([
            'id' => 'no-sector-gate',
            'name' => 'No Sector Gate',
            'slug' => 'no-sector-gate',
            'admin_email' => 'a@b.com',
            'admin_name' => 'A',
            'sector_id' => null,
            'status' => 'active',
        ]);
        $noSector->setInternal('db_name', config('database.connections.mysql.database'));
        $noSector->save();

        tenancy()->initialize($noSector);

        // Clean shared tenant-DB state for the key under test, then install the
        // specialty module via the canonical pivot (no app_settings mirror, so
        // install-state resolves through tenant_module).
        AppSetting::query()->where('key', 'modules.press_releases')->delete();
        TenantModule::query()->updateOrCreate(
            ['tenant_id' => $noSector->id, 'module_key' => 'press_releases'],
            ['is_installed' => true, 'installed_at' => now()]
        );
        Settings::flushCache();

        $this->assertNull(
            $noSector->fresh()->sector,
            'guard: this tenant must have no sector for the test to mean anything'
        );

        $this->assertTrue(
            Settings::isModuleEnabled('press_releases'),
            'an installed specialty module must stay enabled for a sector-less tenant (no total blackout)'
        );
    }
}
