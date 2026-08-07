<?php

namespace Tests\Feature\SubOrgs;

use App\Models\AdminUser;
use Illuminate\Support\Facades\Event;
use Stancl\Tenancy\Events\TenantCreated;
use Stancl\Tenancy\Events\TenantDeleted;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\Feature\Tenancy\CreatesTenant;
use Tests\TestCase;

/**
 * Task 6 (Sub-Organizations P0): tenant-DB `admin_users.sub_org_id` +
 * AdminUser::subOrg()/isMasterAdmin() helpers. Null sub_org_id = master admin
 * spanning all suborgs; a set sub_org_id scopes the admin to one suborg.
 * Nothing enforces the scoping yet — this task only adds the column + model
 * helpers that Task 11's admin UI consumes.
 *
 * Uses the same RefreshTwoDatabases + CreatesTenant idiom as SubOrgModelTest:
 * create a central Tenant row (pointed at the already-migrated test tenant
 * DB) and run tenant-scoped assertions inside $tenant->run().
 */
class AdminUserSubOrgTest extends TestCase
{
    use CreatesTenant, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Event::fake([TenantCreated::class, TenantDeleted::class]);
    }

    public function test_admin_with_null_sub_org_is_master_admin(): void
    {
        $tenant = $this->createTestTenant();

        $tenant->run(function () {
            $admin = AdminUser::factory()->create(['sub_org_id' => null]);

            $this->assertTrue($admin->isMasterAdmin());
        });
    }

    public function test_admin_with_sub_org_is_scoped(): void
    {
        $tenant = $this->createTestTenant();

        $tenant->run(function () {
            $admin = AdminUser::factory()->create(['sub_org_id' => 1]);

            $this->assertFalse($admin->isMasterAdmin());
        });
    }
}
