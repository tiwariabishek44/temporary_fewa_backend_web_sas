<?php

namespace Tests\Feature\SubOrgs;

use App\Models\SubOrg;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Stancl\Tenancy\Events\TenantCreated;
use Stancl\Tenancy\Events\TenantDeleted;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\Feature\Tenancy\CreatesTenant;
use Tests\TestCase;

/**
 * Task 5 (Sub-Organizations P0): tenant-DB `sub_orgs` table + plain Eloquent
 * `SubOrg` model (NOT a stancl VirtualColumn model — this table lives inside
 * each parent tenant's own DB, one row per nested sub-organization).
 *
 * Uses the same RefreshTwoDatabases + CreatesTenant idiom as
 * SeedSubOrgsPermissionsOnInstallTest / TenantsMaxSuborgsColumnTest: create a
 * central Tenant row (pointed at the already-migrated test tenant DB) and run
 * tenant-scoped assertions inside $tenant->run().
 *
 * Task 10 (Sub-Organizations P0) added SubOrgObserver::creating(), which
 * enforces tenants.max_suborgs (default 0 = suborgs disabled) at create
 * time. This test's tenant is unrelated to that cap, so each method raises
 * max_suborgs before creating — see MaxSuborgsEnforcementTest for the
 * enforcement behavior itself.
 *
 * Each method also hard-deletes `sub_orgs` before creating: $tenant->run()
 * bootstraps stancl's DatabaseTenancyBootstrapper, which opens a distinct
 * `tenant` DB connection (Stancl\Tenancy\Database\DatabaseManager::connectToTenant)
 * rather than reusing the already-transaction-wrapped default connection.
 * RefreshTwoDatabases only begins/rolls back a transaction on `[null,
 * 'central']`, so writes made through that separate `tenant` connection
 * commit for real and leak across test methods within the same process —
 * invisible until something counts rows tenant-wide, which SubOrgObserver
 * now does. The delete keeps each method's suborg count self-contained
 * regardless of sibling-method execution order.
 */
class SubOrgModelTest extends TestCase
{
    use CreatesTenant, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Event::fake([TenantCreated::class, TenantDeleted::class]);
    }

    public function test_can_create_and_read_a_sub_org_in_tenant_db(): void
    {
        $tenant = $this->createTestTenant();
        $tenant->update(['max_suborgs' => 1]);

        $tenant->run(function () {
            DB::table('sub_orgs')->delete();

            $suborg = SubOrg::create([
                'slug' => 'ktm',
                'name_en' => 'Kathmandu Branch',
                'name_ne' => 'काठमाडौं शाखा',
                'status' => 'active',
            ]);

            $this->assertTrue($suborg->isActive());
            $this->assertFalse($suborg->isSuspended());
            $this->assertDatabaseHas('sub_orgs', ['slug' => 'ktm']);
        });
    }

    public function test_suspended_status_reports_correctly(): void
    {
        $tenant = $this->createTestTenant();
        $tenant->update(['max_suborgs' => 1]);

        $tenant->run(function () {
            DB::table('sub_orgs')->delete();

            $suborg = SubOrg::create([
                'slug' => 'pkr',
                'name_en' => 'Pokhara Branch',
                'status' => 'suspended',
            ]);

            $this->assertFalse($suborg->isActive());
            $this->assertTrue($suborg->isSuspended());
        });
    }
}
