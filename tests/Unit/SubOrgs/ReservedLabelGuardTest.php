<?php

namespace Tests\Unit\SubOrgs;

use App\Models\Domain;
use App\Support\SubOrgs\ReservedLabelGuard;
use Illuminate\Support\Facades\Event;
use Stancl\Tenancy\Events\TenantCreated;
use Stancl\Tenancy\Events\TenantDeleted;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\Feature\Tenancy\CreatesTenant;
use Tests\TestCase;

/**
 * Task D5 (Sub-Orgs Phase D plan, docs/superpowers/plans/2026-07-06-suborgs-
 * phaseD-nested-host.md §3.2): `ReservedLabelGuard` — the central-registry
 * predicate pair that backs the reserved-label collision guard.
 *
 * Sub-org rows live in per-tenant DBs, so "does any sub-org anywhere have
 * this slug" is answered via the CENTRAL `domains` table instead (every live,
 * routable sub-org host is registered there as a full-host row with a
 * non-null `sub_org_id` — see SubOrgObserver::created(), Phase D task D8).
 * That means this class only ever touches the central connection (`domains`
 * + `tenants`), so a plain central-DB test — no `$tenant->run()`, no tenant
 * DB writes — is sufficient and avoids the cross-connection leak noted in
 * IdentifySubOrgMiddlewareTest's docblock.
 *
 * These predicates are the load-bearing defense-in-depth for the cross-
 * tenant-leak class from the 2026-05-14 incident (plan §3.1): they don't
 * change routing behavior themselves, but make it impossible to CREATE the
 * colliding rows that the fallback leftmost-label matcher could mis-resolve.
 */
class ReservedLabelGuardTest extends TestCase
{
    use CreatesTenant, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Event::fake([TenantCreated::class, TenantDeleted::class]);
    }

    public function test_suborg_labels_in_use_extracts_first_label_lowercased_and_unique(): void
    {
        $tenant = $this->createTestTenant('acme');

        Domain::create([
            'tenant_id' => $tenant->id,
            'domain' => 'uae.acme.fewaoms.com',
            'sub_org_id' => 1,
        ]);
        // Mixed-case duplicate label -- must collapse with the row above
        // once lowercased (labels are case-insensitive subdomains).
        Domain::create([
            'tenant_id' => $tenant->id,
            'domain' => 'UAE.acme2.fewaoms.com',
            'sub_org_id' => 2,
        ]);
        Domain::create([
            'tenant_id' => $tenant->id,
            'domain' => 'ktm.acme.fewaoms.com',
            'sub_org_id' => 3,
        ]);

        $labels = ReservedLabelGuard::suborgLabelsInUse();

        $this->assertContains('uae', $labels);
        $this->assertContains('ktm', $labels);
        $this->assertCount(2, $labels, 'the two uae/UAE rows must collapse into a single label');
    }

    public function test_suborg_labels_in_use_ignores_rows_with_null_sub_org_id(): void
    {
        $tenant = $this->createTestTenant('acme');

        // Plain tenant master-host row (today's normal domain) -- null
        // sub_org_id, must never be treated as a "suborg label in use".
        Domain::create([
            'tenant_id' => $tenant->id,
            'domain' => 'acme.fewaoms.com',
        ]);

        $this->assertSame([], ReservedLabelGuard::suborgLabelsInUse());
    }

    public function test_tenant_slug_collides_with_suborg_true_when_registered_and_case_insensitive(): void
    {
        $tenant = $this->createTestTenant('acme');

        Domain::create([
            'tenant_id' => $tenant->id,
            'domain' => 'uae.acme.fewaoms.com',
            'sub_org_id' => 1,
        ]);

        $this->assertTrue(ReservedLabelGuard::tenantSlugCollidesWithSuborg('uae'));
        $this->assertTrue(ReservedLabelGuard::tenantSlugCollidesWithSuborg('UAE'));
    }

    public function test_tenant_slug_collides_with_suborg_false_when_not_registered(): void
    {
        $tenant = $this->createTestTenant('acme');

        Domain::create([
            'tenant_id' => $tenant->id,
            'domain' => 'ktm.acme.fewaoms.com',
            'sub_org_id' => 1,
        ]);

        $this->assertFalse(ReservedLabelGuard::tenantSlugCollidesWithSuborg('uae'));
    }

    public function test_suborg_slug_collides_with_tenant_true_for_reserved_words_case_insensitive(): void
    {
        $this->assertTrue(ReservedLabelGuard::suborgSlugCollidesWithTenant('app'));
        $this->assertTrue(ReservedLabelGuard::suborgSlugCollidesWithTenant('admin'));
        $this->assertTrue(ReservedLabelGuard::suborgSlugCollidesWithTenant('superadmin'));
        $this->assertTrue(ReservedLabelGuard::suborgSlugCollidesWithTenant('SuperAdmin'));
    }

    public function test_suborg_slug_collides_with_tenant_true_for_existing_tenant_slug_case_insensitive(): void
    {
        $this->createTestTenant('uae');

        $this->assertTrue(ReservedLabelGuard::suborgSlugCollidesWithTenant('uae'));
        $this->assertTrue(ReservedLabelGuard::suborgSlugCollidesWithTenant('UAE'));
    }

    public function test_suborg_slug_collides_with_tenant_false_otherwise(): void
    {
        $this->createTestTenant('acme');

        $this->assertFalse(ReservedLabelGuard::suborgSlugCollidesWithTenant('ktm'));
    }
}
