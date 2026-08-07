<?php

namespace Tests\Feature\SubOrgs;

use App\Models\Tenant;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;
use Stancl\Tenancy\Events\TenantCreated;
use Stancl\Tenancy\Events\TenantDeleted;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\Feature\Tenancy\CreatesTenant;
use Tests\TestCase;

/**
 * Task 4 (Sub-Organizations P0): central `tenants.max_suborgs` cap column.
 *
 * 0 = suborgs disabled for the tenant (default). Enforced later at
 * suborg-create (Task 10). `Tenant` uses stancl VirtualColumn, so
 * `max_suborgs` must be listed in Tenant::getCustomColumns() to be treated
 * as a real column rather than folded into the `data` JSON blob.
 *
 * Uses RefreshTwoDatabases + CreatesTenant (same idiom as
 * SeedSubOrgsPermissionsOnInstallTest) to create its own tenant rather than
 * assuming one pre-exists in the isolated test DB — the central `tenants`
 * table is empty by default after migrate:fresh.
 *
 * NOTE: `(int) $tenant->max_suborgs === 0` is true whether the attribute is
 * a real column defaulting to 0 OR simply absent (PHP casts null to 0), so
 * that assertion alone can't prove the column exists. Reading the value back
 * through Eloquent doesn't prove it either: stancl VirtualColumn's
 * `retrieved` hook unpacks `data->max_suborgs` onto the model's attributes on
 * every fetch (see vendor/stancl/virtualcolumn/src/VirtualColumn.php), so a
 * value that was folded into the `data` JSON blob looks identical to a real
 * column value once the model rehydrates — an Eloquent-level write/read
 * round-trip cannot distinguish the two (same trap documented in
 * tests/Feature/Tenancy/StorageQuotaTest.php:89-90). This test instead (1)
 * asserts the column exists in the schema, then (2) writes through Eloquent
 * and asserts directly against the RAW physical `tenants` row — plus asserts
 * the raw `data` JSON blob does NOT contain a `max_suborgs` key — which is
 * the only way to actually prove `max_suborgs` is registered in
 * Tenant::getCustomColumns() rather than silently redirected into `data`.
 */
class TenantsMaxSuborgsColumnTest extends TestCase
{
    use CreatesTenant, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Event::fake([TenantCreated::class, TenantDeleted::class]);
    }

    public function test_tenant_has_max_suborgs_defaulting_to_zero(): void
    {
        $conn = config('tenancy.database.central_connection', 'central');

        $this->assertTrue(
            Schema::connection($conn)->hasColumn('tenants', 'max_suborgs'),
            'tenants.max_suborgs must exist on the central connection'
        );

        $tenant = $this->createTestTenant();
        $tenant->refresh();

        $this->assertSame(0, (int) $tenant->max_suborgs);

        // Write through Eloquent, then bypass the attribute layer entirely
        // and inspect the physical row. This is the only proof that actually
        // distinguishes "real column" from "folded into data JSON", because
        // VirtualColumn's `retrieved` hook makes both cases read back
        // identically through $tenant->max_suborgs (see docblock above).
        $tenant->max_suborgs = 5;
        $tenant->save();

        $row = DB::connection($conn)->table('tenants')->where('id', $tenant->id)->first();

        $this->assertSame(
            5,
            (int) $row->max_suborgs,
            'the physical tenants.max_suborgs column must contain the written value'
        );

        $data = json_decode($row->data ?? '{}', true) ?: [];
        $this->assertArrayNotHasKey(
            'max_suborgs',
            $data,
            'max_suborgs must NOT be folded into the data JSON column — if it is, '.
            'it is not registered in Tenant::getCustomColumns()'
        );
    }
}
