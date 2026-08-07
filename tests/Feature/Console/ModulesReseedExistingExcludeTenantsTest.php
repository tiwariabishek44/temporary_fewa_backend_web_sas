<?php

namespace Tests\Feature\Console;

use App\Events\ModuleStateChanged;
use App\Models\ModuleSector;
use App\Models\Sector;
use App\Models\Tenant;
use App\Support\Modules\ModuleRegistry;
use Database\Seeders\ModuleSectorSeeder;
use Database\Seeders\SectorSeeder;
use Illuminate\Support\Facades\Event;
use Stancl\Tenancy\Events\TenantCreated;
use Stancl\Tenancy\Events\TenantDeleted;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * `modules:reseed-existing` must honour the `exclude_tenants` DENYLIST.
 *
 * The command resolves its module set via ModuleRegistry::forSector($sectorKey)
 * WITHOUT the tenant slug (the null-caller contract — see forSector's docblock),
 * so forSector's exclude_tenants subtraction cannot fire there. The command must
 * re-apply the denylist per-tenant, exactly like
 * ModuleStateService::provisionDefaultsForNewTenant().
 *
 * THE CRASH THIS PINS: an excluded tenant that has NO prior `tenant_module` row
 * for the excluded module, whose sector pivot carries the module with
 * `override_default_install = 1`. Before the fix, forSector() returned the
 * module, shouldInstall was forced true, and setInstalled() threw
 * TenantExcludedException — uncaught in the install loop — aborting the reseed
 * for every REMAINING tenant in the fleet run. After the fix the module is
 * rejected up-front (belt-and-braces: the loop also catches the exception), so
 * the command completes with exit 0 and writes no install row.
 *
 * Uses the REAL manifest pairing (business_directory ⇎ ncda).
 */
class ModulesReseedExistingExcludeTenantsTest extends TestCase
{
    use RefreshDatabase;

    private const MODULE = 'business_directory';

    protected function setUp(): void
    {
        parent::setUp();

        // Suppress the real tenancy pipeline + the mirror listener (which would
        // switch into a tenant DB that doesn't exist in tests).
        Event::fake([TenantCreated::class, TenantDeleted::class, ModuleStateChanged::class]);

        $this->seed(SectorSeeder::class);
        $this->seed(ModuleSectorSeeder::class);
        ModuleRegistry::flush();

        $this->assertSame(
            ['ncda'],
            ModuleRegistry::get(self::MODULE)?->excludeTenants,
            'guard: meaningless unless the manifest still denylists ncda from business_directory',
        );
    }

    private function makeTenant(string $slug, int $sectorId): Tenant
    {
        return Tenant::create([
            'id' => $slug, 'name' => ucfirst($slug), 'slug' => $slug,
            'admin_email' => "a@{$slug}.test", 'admin_name' => 'A',
            'sector_id' => $sectorId, 'status' => 'active',
        ]);
    }

    /**
     * Force-install the excluded module into the tenant's sector: this is the
     * ONLY path that makes it a reseed candidate (default_install is false), and
     * is exactly the reachability that used to crash the command.
     */
    private function forceInstallInSector(int $sectorId): void
    {
        ModuleSector::query()->updateOrCreate(
            ['sector_id' => $sectorId, 'module_key' => self::MODULE],
            ['override_default_install' => true, 'sort_order' => 0],
        );
        ModuleRegistry::flush();
    }

    public function test_reseed_skips_the_excluded_module_and_completes_without_throwing(): void
    {
        $sector = Sector::where('key', 'cooperative')->firstOrFail();
        $ncda = $this->makeTenant('ncda', $sector->id);
        $this->forceInstallInSector($sector->id);

        // Precondition: no prior row for the excluded module — the exact state
        // that made setInstalled() reachable and the crash possible.
        $this->assertDatabaseMissing('tenant_module', [
            'tenant_id' => $ncda->id,
            'module_key' => self::MODULE,
        ], 'central');

        // Must NOT throw, and must exit 0 (a crash would surface as a non-zero
        // exit / an exception bubbling out of artisan()).
        $this->artisan('modules:reseed-existing', ['--tenant' => $ncda->id])
            ->assertExitCode(0);

        // The excluded module was never installed for the excluded tenant.
        $this->assertDatabaseMissing('tenant_module', [
            'tenant_id' => $ncda->id,
            'module_key' => self::MODULE,
            'is_installed' => 1,
        ], 'central');

        // Proof the loop actually RAN to completion rather than aborting before
        // it reached anything: a normal default-install module for this sector
        // still got reseeded.
        $this->assertDatabaseHas('tenant_module', [
            'tenant_id' => $ncda->id,
            'module_key' => 'chats',
            'is_installed' => 1,
        ], 'central');
    }

    /**
     * The reject() must be PER-TENANT, not over-broad: a non-excluded tenant in
     * the SAME sector, with the SAME force-install pivot, must still get the
     * module — otherwise the denylist would silently stop ~12 tenants from
     * reseeding their directory.
     */
    public function test_reseed_still_installs_the_module_for_a_non_excluded_sibling(): void
    {
        $sector = Sector::where('key', 'cooperative')->firstOrFail();
        $sibling = $this->makeTenant('api', $sector->id);
        $this->forceInstallInSector($sector->id);

        $this->artisan('modules:reseed-existing', ['--tenant' => $sibling->id])
            ->assertExitCode(0);

        $this->assertDatabaseHas('tenant_module', [
            'tenant_id' => $sibling->id,
            'module_key' => self::MODULE,
            'is_installed' => 1,
        ], 'central');
    }
}
