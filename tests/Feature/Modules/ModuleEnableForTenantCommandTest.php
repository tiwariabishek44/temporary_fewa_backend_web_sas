<?php

namespace Tests\Feature\Modules;

use App\Events\ModuleStateChanged;
use App\Models\TenantModule;
use Illuminate\Support\Facades\Event;
use Stancl\Tenancy\Events\TenantCreated;
use Stancl\Tenancy\Events\TenantDeleted;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\Feature\Tenancy\CreatesTenant;
use Tests\TestCase;

/**
 * `module:enable-for-tenant` is how an operator installs a one-tenant module.
 * Since tenant-locked modules (`only_tenants`) make
 * ModuleStateService::guardSectorAllowsModule() throw
 * SectorDoesNotAllowException for a non-allowlisted tenant, the command must
 * translate that into a clear refusal + non-zero exit rather than an unhandled
 * stack trace — and must still install normally for the allowlisted tenant.
 *
 * The stale-row pair below is the operator trap the reviewer flagged: prod has
 * four non-ncda tenants (002 / api / sagarmatha / namf) carrying
 * `tenant_module.is_installed = 1` for `medicines` and `availability_networks`
 * while the runtime gate has both hard-off. The command must never answer that
 * state with "No change — already installed" + exit 0, and `--off` must remain the
 * working escape hatch that clears the row.
 */
class ModuleEnableForTenantCommandTest extends TestCase
{
    use CreatesTenant, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // ModuleStateChanged is faked as well: its MirrorModuleStateToTenant
        // listener calls $tenant->run(), which reconnects the tenant connection
        // and would drop it out of RefreshDatabase's transaction (leaking
        // app_settings rows into later tests). The command's contract under test
        // is the guard + the tenant_module pivot write, both central.
        Event::fake([TenantCreated::class, TenantDeleted::class, ModuleStateChanged::class]);
    }

    public function test_refuses_a_tenant_locked_module_for_a_non_allowlisted_tenant(): void
    {
        $tenant = $this->createTestTenant('othertenant');

        // One substring per output LINE: PendingCommand matches each expected
        // substring against a distinct doWrite() call, so two substrings that
        // live on the same line would leave the second unsatisfied.
        $this->artisan('module:enable-for-tenant', ['module' => 'medicines', 'tenant' => 'othertenant'])
            ->expectsOutputToContain("Refused: 'medicines' is tenant-locked")
            ->expectsOutputToContain('Allowed tenant(s): ncda.')
            ->assertExitCode(1);

        $this->assertDatabaseMissing('tenant_module', [
            'tenant_id' => $tenant->id,
            'module_key' => 'medicines',
            'is_installed' => true,
        ], 'central');
    }

    public function test_installs_a_tenant_locked_module_for_its_allowlisted_tenant(): void
    {
        $tenant = $this->createTestTenant('ncda');

        $this->artisan('module:enable-for-tenant', ['module' => 'medicines', 'tenant' => 'ncda'])
            ->assertExitCode(0);

        $this->assertTrue(
            (bool) TenantModule::query()
                ->where('tenant_id', $tenant->id)
                ->where('module_key', 'medicines')
                ->value('is_installed'),
            'the allowlisted ncda tenant must still be able to install a locked module',
        );
    }

    public function test_unknown_module_key_fails_cleanly(): void
    {
        $this->createTestTenant('othertenant');

        $this->artisan('module:enable-for-tenant', ['module' => 'not_a_module', 'tenant' => 'othertenant'])
            ->expectsOutputToContain('Unknown module key')
            ->assertExitCode(1);
    }

    /**
     * The trap: a stale `is_installed = 1` row on a non-allowlisted tenant used to
     * hit the idempotent early-exit and report "No change — already installed" with
     * exit 0 — BEFORE the tenant-lock guard was ever consulted. That is the exact
     * opposite of the truth (the module is hard-disabled at runtime), and this is the
     * command an operator would run against the four affected prod tenants.
     */
    public function test_stale_installed_row_on_a_locked_module_refuses_instead_of_reporting_no_change(): void
    {
        $tenant = $this->createTestTenant('othertenant');

        // Force the prod shape: pivot says installed, tenant is off the allowlist.
        TenantModule::create([
            'tenant_id' => $tenant->id,
            'module_key' => 'medicines',
            'is_installed' => true,
        ]);

        $this->artisan('module:enable-for-tenant', ['module' => 'medicines', 'tenant' => 'othertenant'])
            ->doesntExpectOutputToContain('No change')
            ->expectsOutputToContain("Refused: 'medicines' is tenant-locked")
            ->expectsOutputToContain('STALE ROW')
            ->expectsOutputToContain('--off')
            ->assertExitCode(1);
    }

    /**
     * `--off` is how the owner cleans the stale prod rows up, so uninstall must stay
     * reachable for a locked module on a NON-allowlisted tenant: setInstalled(false)
     * only runs guardNoDependentsInstalled(), and nothing `requires` these modules.
     */
    public function test_off_still_uninstalls_a_locked_module_for_a_non_allowlisted_tenant(): void
    {
        $tenant = $this->createTestTenant('othertenant');

        TenantModule::create([
            'tenant_id' => $tenant->id,
            'module_key' => 'medicines',
            'is_installed' => true,
        ]);

        $this->artisan('module:enable-for-tenant', ['module' => 'medicines', 'tenant' => 'othertenant', '--off' => true])
            ->expectsOutputToContain("Uninstalled 'medicines' for tenant 'othertenant'")
            ->assertExitCode(0);

        $this->assertFalse(
            (bool) TenantModule::query()
                ->where('tenant_id', $tenant->id)
                ->where('module_key', 'medicines')
                ->value('is_installed'),
            '--off must clear the stale install row even though the tenant can never install the module',
        );
    }

    /**
     * The INVERSE lock (`exclude_tenants`): `business_directory` denylists `ncda`,
     * which runs the `ncda_business_directory` fork instead. The command must
     * surface TenantExcludedException as the same one-line refusal the
     * only_tenants path gives — never a stack trace.
     */
    public function test_refuses_an_excluded_tenant(): void
    {
        $tenant = $this->createTestTenant('ncda');

        $this->artisan('module:enable-for-tenant', ['module' => 'business_directory', 'tenant' => 'ncda'])
            ->expectsOutputToContain("Refused: 'business_directory' excludes this tenant (exclude_tenants)")
            ->expectsOutputToContain('Excluded tenant(s): ncda.')
            ->assertExitCode(1);

        $this->assertDatabaseMissing('tenant_module', [
            'tenant_id' => $tenant->id,
            'module_key' => 'business_directory',
            'is_installed' => true,
        ], 'central');
    }

    /**
     * NCDA's real state today: `business_directory` is installed. Re-running the
     * install must NOT hit the idempotent "No change — already installed" early
     * exit (that would tell the operator the duplicate is fine); it must refuse,
     * flag the LEFTOVER row and point at `--off`.
     */
    public function test_leftover_row_on_an_excluded_tenant_refuses_instead_of_reporting_no_change(): void
    {
        $tenant = $this->createTestTenant('ncda');

        // The prod shape this whole change exists to clean up.
        TenantModule::create([
            'tenant_id' => $tenant->id,
            'module_key' => 'business_directory',
            'is_installed' => true,
        ]);

        $this->artisan('module:enable-for-tenant', ['module' => 'business_directory', 'tenant' => 'ncda'])
            ->doesntExpectOutputToContain('No change')
            ->expectsOutputToContain("Refused: 'business_directory' excludes this tenant (exclude_tenants)")
            ->expectsOutputToContain('LEFTOVER ROW')
            ->expectsOutputToContain('--off')
            ->assertExitCode(1);
    }

    /**
     * THE PRODUCTION UNBLOCK: `--off` is exactly how NCDA's leftover legacy
     * `business_directory` row gets cleared. The denylist must never block the
     * uninstall, or the row it exists to remove could never be removed.
     */
    public function test_off_clears_an_excluded_tenants_leftover_row(): void
    {
        $tenant = $this->createTestTenant('ncda');

        TenantModule::create([
            'tenant_id' => $tenant->id,
            'module_key' => 'business_directory',
            'is_installed' => true,
        ]);

        $this->artisan('module:enable-for-tenant', ['module' => 'business_directory', 'tenant' => 'ncda', '--off' => true])
            ->expectsOutputToContain("Uninstalled 'business_directory' for tenant 'ncda'")
            ->assertExitCode(0);

        $this->assertFalse(
            (bool) TenantModule::query()
                ->where('tenant_id', $tenant->id)
                ->where('module_key', 'business_directory')
                ->value('is_installed'),
            '--off must clear the excluded tenant\'s leftover install row',
        );
    }
}
