<?php

namespace Tests\Feature\SubOrgs;

use Illuminate\Support\Facades\Schema;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * Task 3 (Sub-Organizations P0): central `domains.sub_org_id` column.
 *
 * Nothing reads this column yet — it's a soft, nullable cross-DB pointer from
 * a central `domains` row to a tenant-DB `sub_orgs.id` row, laid down ahead of
 * the host-resolution middleware (Task 9) that will consume it.
 *
 * Uses RefreshTwoDatabases so this file is self-contained: it triggers
 * migrate:fresh against the central connection itself rather than depending
 * on test execution order / another test having migrated first.
 */
class DomainsSubOrgColumnTest extends TestCase
{
    use RefreshDatabase;

    public function test_domains_has_nullable_sub_org_id(): void
    {
        $conn = config('tenancy.database.central_connection', 'central');

        $this->assertTrue(
            Schema::connection($conn)->hasColumn('domains', 'sub_org_id'),
            'domains.sub_org_id must exist on the central connection'
        );

        $columns = collect(Schema::connection($conn)->getColumns('domains'));
        $subOrgId = $columns->firstWhere('name', 'sub_org_id');

        $this->assertNotNull($subOrgId, 'domains.sub_org_id column metadata must be readable');
        $this->assertTrue($subOrgId['nullable'], 'domains.sub_org_id must be nullable');
    }
}
