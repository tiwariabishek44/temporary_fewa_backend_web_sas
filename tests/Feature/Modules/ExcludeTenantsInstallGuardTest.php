<?php

namespace Tests\Feature\Modules;

use App\Events\ModuleStateChanged;
use App\Models\ModuleSector;
use App\Models\TenantModule;
use App\Services\Modules\Exceptions\TenantExcludedException;
use App\Services\Modules\ModuleStateService;
use App\Support\Modules\ModuleRegistry;
use Illuminate\Support\Facades\Event;
use Stancl\Tenancy\Events\TenantCreated;
use Stancl\Tenancy\Events\TenantDeleted;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\Feature\Tenancy\CreatesTenant;
use Tests\TestCase;

/**
 * Install-time enforcement of the `exclude_tenants` DENYLIST
 * (ModuleStateService::guardTenantNotExcluded()) — the mirror image of
 * NcdaBusinessDirectoryInstallGuardTest, which pins the `only_tenants`
 * ALLOWLIST.
 *
 * Visibility (does the module show up in the App Store at all?) is covered
 * DB-free by tests/Unit/Modules/ForSectorExcludeTenantsFilterTest. This suite
 * covers the harder guarantee: even if a caller reaches setInstalled() anyway
 * (a hand-written artisan invocation, a stale App Store payload, a superadmin
 * script), the install is REFUSED. Hiding a button is not a guard; this is.
 *
 * Uses the REAL manifest denylist (`business_directory` excludes `ncda`) rather
 * than a synthetic config, so the prod-critical pairing is what is actually
 * pinned.
 *
 * The three properties that matter, and why:
 *
 *  1. The excluded tenant (`ncda`) CANNOT install → TenantExcludedException.
 *     This is the root-cause guard. NCDA runs the `ncda_business_directory`
 *     fork; re-installing the generic module recreates the duplicate sidebar
 *     group / public pages / API that this change removes.
 *
 *  2. A NON-excluded tenant in the SAME sector CAN still install. This is the
 *     `002` / `api` regression. The denylist is per-TENANT, not per-sector —
 *     the pharma↔business_directory pivot legitimately serves NCDA's siblings,
 *     which is exactly why detaching the pivot was not an option.
 *
 *  3. UNINSTALL of an excluded tenant's existing row still SUCCEEDS. This is
 *     load-bearing for the production fix: NCDA carries a leftover
 *     `tenant_module` row today, and `--off` is how it gets cleared. A denylist
 *     that also blocked removal would wedge the very row it exists to delete.
 */
class ExcludeTenantsInstallGuardTest extends TestCase
{
    use CreatesTenant, RefreshDatabase;

    /** The real manifest pairing this guard exists for. */
    private const MODULE = 'business_directory';

    private const EXCLUDED_TENANT = 'ncda';

    protected function setUp(): void
    {
        parent::setUp();

        // ModuleStateChanged is faked too: its MirrorModuleStateToTenant listener
        // calls $tenant->run(), which reconnects the tenant connection and drops
        // it out of RefreshDatabase's transaction — COMMITTING app_settings.modules.*
        // rows that then leak into every later test that reads isModuleEnabled()
        // (the exact trap ModuleEnableForTenantCommandTest documents). The contract
        // under test is the install guard + the central tenant_module write, both of
        // which fire before the event, so suppressing the listener changes nothing here.
        Event::fake([TenantCreated::class, TenantDeleted::class, ModuleStateChanged::class]);
        ModuleRegistry::flush();

        $this->assertSame(
            [self::EXCLUDED_TENANT],
            ModuleRegistry::get(self::MODULE)?->excludeTenants,
            'guard: this suite is meaningless unless the manifest still denylists ncda from business_directory',
        );
    }

    /**
     * Attach the module to the tenant's sector, so the ORDINARY sector gate
     * (guardSectorAllowsModule) would happily allow the install. Without this,
     * a refusal could be the sector check rather than the denylist, and the
     * test would pass for the wrong reason.
     */
    private function attachModuleToSector(int $sectorId, ?bool $overrideDefaultInstall = null): void
    {
        ModuleSector::query()->updateOrCreate(
            ['sector_id' => $sectorId, 'module_key' => self::MODULE],
            ['override_default_install' => $overrideDefaultInstall, 'sort_order' => 0],
        );

        // forSector() memoizes the sector→keys lookup; the pivot row just
        // written must be visible to the provisioning run below.
        ModuleRegistry::flush();
    }

    public function test_excluded_tenant_cannot_install_the_module(): void
    {
        $ncda = $this->createTestTenant(self::EXCLUDED_TENANT);
        // Sector says YES — only the denylist may refuse this.
        $this->attachModuleToSector($ncda->sector_id);

        $this->expectException(TenantExcludedException::class);

        app(ModuleStateService::class)->setInstalled($ncda->fresh(), self::MODULE, true);
    }

    public function test_excluded_tenant_install_writes_no_row(): void
    {
        $ncda = $this->createTestTenant(self::EXCLUDED_TENANT);
        $this->attachModuleToSector($ncda->sector_id);

        try {
            app(ModuleStateService::class)->setInstalled($ncda->fresh(), self::MODULE, true);
            $this->fail('the excluded tenant must not be able to install the module');
        } catch (TenantExcludedException $e) {
            // The guard must run BEFORE any write — a refusal that still left an
            // is_installed row behind would recreate the duplicate directory.
            $this->assertSame(self::MODULE, $e->moduleKey);
            $this->assertSame(self::EXCLUDED_TENANT, $e->tenantSlug);
        }

        // tenant_module is a CENTRAL table (TenantModule::$connection = 'central').
        $this->assertDatabaseMissing('tenant_module', [
            'tenant_id' => $ncda->id,
            'module_key' => self::MODULE,
        ], 'central');
    }

    /**
     * THE `002` / `api` REGRESSION. ~12 tenants run the generic directory and
     * must be completely unaffected — including the ones sharing NCDA's sector.
     */
    public function test_non_excluded_tenant_in_the_same_sector_can_still_install(): void
    {
        $ncda = $this->createTestTenant(self::EXCLUDED_TENANT);
        $sibling = $this->createTestTenant('api');

        $this->assertSame(
            $ncda->sector_id,
            $sibling->sector_id,
            'guard: the sibling must share NCDA\'s sector, or this proves nothing about the pivot staying attached',
        );

        $this->attachModuleToSector($sibling->sector_id);

        app(ModuleStateService::class)->setInstalled($sibling->fresh(), self::MODULE, true);

        $this->assertDatabaseHas('tenant_module', [
            'tenant_id' => $sibling->id,
            'module_key' => self::MODULE,
            'is_installed' => true,
        ], 'central');
    }

    /**
     * THE PRODUCTION UNBLOCK. NCDA's leftover legacy row is removed with
     * `module:enable-for-tenant business_directory ncda --off`. If the denylist
     * blocked uninstall too, that row could never be cleared and the entire fix
     * would be undeployable.
     */
    public function test_uninstall_of_an_excluded_tenants_leftover_row_still_succeeds(): void
    {
        $ncda = $this->createTestTenant(self::EXCLUDED_TENANT);

        // Reproduce prod: the row predates the denylist, so it exists even though
        // setInstalled() would now refuse to create it.
        TenantModule::create([
            'tenant_id' => $ncda->id,
            'module_key' => self::MODULE,
            'is_installed' => true,
        ]);

        app(ModuleStateService::class)->setInstalled($ncda->fresh(), self::MODULE, false);

        $this->assertDatabaseHas('tenant_module', [
            'tenant_id' => $ncda->id,
            'module_key' => self::MODULE,
            'is_installed' => false,
        ], 'central');
    }

    /**
     * Provisioning must not auto-install an excluded module. `default_install`
     * is false for business_directory, so the ONLY way the module could be
     * auto-installed for a new tenant is a `module_sector` row with
     * override_default_install = 1 — which is precisely the path
     * provisionDefaultsForNewTenant() re-applies the denylist against. Without
     * that reject(), setInstalled() would throw TenantExcludedException and
     * ABORT the whole provisioning run.
     */
    public function test_provisioning_a_new_excluded_tenant_skips_the_module(): void
    {
        $ncda = $this->createTestTenant(self::EXCLUDED_TENANT);
        // The sector force-installs this module for everyone it provisions.
        $this->attachModuleToSector($ncda->sector_id, overrideDefaultInstall: true);

        // Must NOT throw — provisioning has to complete.
        $result = app(ModuleStateService::class)->provisionDefaultsForNewTenant($ncda->fresh());

        $this->assertNotContains(
            self::MODULE,
            $result['installed_keys'],
            'an excluded module must never be auto-installed at provisioning',
        );
        $this->assertNotContains(
            self::MODULE,
            $result['visible_keys'],
            'an excluded module must not even be considered for the tenant',
        );

        $this->assertDatabaseMissing('tenant_module', [
            'tenant_id' => $ncda->id,
            'module_key' => self::MODULE,
            'is_installed' => true,
        ], 'central');
    }

    /**
     * The same provisioning run, for a NON-excluded tenant in the SAME sector,
     * MUST install the module — otherwise the reject() above would be silently
     * over-broad (e.g. a null-slug bug) and would quietly stop ~12 tenants from
     * ever provisioning their directory.
     */
    public function test_provisioning_a_non_excluded_tenant_still_installs_the_module(): void
    {
        $sibling = $this->createTestTenant('api');
        $this->attachModuleToSector($sibling->sector_id, overrideDefaultInstall: true);

        $result = app(ModuleStateService::class)->provisionDefaultsForNewTenant($sibling->fresh());

        $this->assertContains(self::MODULE, $result['installed_keys']);

        $this->assertDatabaseHas('tenant_module', [
            'tenant_id' => $sibling->id,
            'module_key' => self::MODULE,
            'is_installed' => true,
        ], 'central');
    }
}
