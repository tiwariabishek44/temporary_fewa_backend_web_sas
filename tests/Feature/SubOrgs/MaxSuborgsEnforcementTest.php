<?php

namespace Tests\Feature\SubOrgs;

use App\Exceptions\SubOrgLimitExceededException;
use App\Models\SubOrg;
use Illuminate\Support\Facades\Event;
use Stancl\Tenancy\Events\TenantCreated;
use Stancl\Tenancy\Events\TenantDeleted;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\Feature\Tenancy\CreatesTenant;
use Tests\TestCase;

/**
 * Task 10 (Sub-Organizations P0): `tenants.max_suborgs` (Task 4) enforced at
 * suborg-create via `SubOrgObserver::creating()`, mirroring how
 * `TenantStorageObserver` enforces the storage quota.
 *
 * Uses the same RefreshTwoDatabases + CreatesTenant idiom as the sibling
 * SubOrgs tests (SubOrgModelTest, TenantsMaxSuborgsColumnTest): create a
 * central Tenant row (pointed at the already-migrated test tenant DB) and run
 * tenant-scoped assertions inside $tenant->run() so `tenant()` resolves to
 * the same instance whose `max_suborgs` we set.
 */
class MaxSuborgsEnforcementTest extends TestCase
{
    use CreatesTenant, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Event::fake([TenantCreated::class, TenantDeleted::class]);
    }

    public function test_cannot_exceed_max_suborgs(): void
    {
        $tenant = $this->createTestTenant();
        $tenant->update(['max_suborgs' => 1]); // cap = 1

        $tenant->run(function () {
            SubOrg::create(['slug' => 'a', 'name_en' => 'A', 'status' => 'active']); // ok (1/1)

            $this->expectException(SubOrgLimitExceededException::class);
            SubOrg::create(['slug' => 'b', 'name_en' => 'B', 'status' => 'active']); // 2 > 1 -> throw
        });
    }

    /**
     * Regression for the Critical review finding: SubOrgObserver used to
     * count via withoutGlobalScopes(), which strips SoftDeletingScope and
     * makes a soft-deleted suborg count against the cap forever. A trashed
     * suborg must free its slot so a new one can be created in its place.
     */
    public function test_soft_deleted_suborg_frees_its_slot(): void
    {
        $tenant = $this->createTestTenant();
        $tenant->update(['max_suborgs' => 1]); // cap = 1

        $tenant->run(function () {
            $a = SubOrg::create(['slug' => 'a', 'name_en' => 'A', 'status' => 'active']); // ok (1/1)
            $a->delete(); // soft-delete -> frees the slot

            $b = SubOrg::create(['slug' => 'b', 'name_en' => 'B', 'status' => 'active']); // ok (1/1 again)

            $this->assertNotNull($b->id);
            $this->assertTrue($b->exists);
        });
    }
}
