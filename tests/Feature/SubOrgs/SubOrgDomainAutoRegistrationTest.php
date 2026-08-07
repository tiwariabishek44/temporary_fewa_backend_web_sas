<?php

namespace Tests\Feature\SubOrgs;

use App\Models\Domain;
use App\Models\SubOrg;
use App\Support\SubOrgs\ReservedLabelGuard;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Stancl\Tenancy\Events\TenantCreated;
use Stancl\Tenancy\Events\TenantDeleted;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\Feature\Tenancy\CreatesTenant;
use Tests\TestCase;

/**
 * Task D8 (Sub-Orgs Phase D plan, docs/superpowers/plans/2026-07-06-suborgs-
 * phaseD-nested-host.md §4): `SubOrgObserver::created()` auto-registers a
 * central `domains` row the moment a sub-org is created, so the nested-host
 * resolver (D1/D2) and `ReservedLabelGuard` (D5, already shipped) always see
 * a complete, authoritative index of every live sub-org host without an
 * operator having to remember a manual step.
 *
 * Mirrors the CreatesTenant + RefreshTwoDatabases idiom used throughout
 * tests/Feature/SubOrgs (see IdentifySubOrgMiddlewareTest/SubOrgModelTest):
 * `sub_orgs` lives in the tenant DB, so SubOrg::create() must run inside
 * $tenant->run(); `domains` is central, so RefreshTwoDatabases's transaction
 * wrapping (`[null, 'central']`) keeps those rows self-contained per test
 * without an explicit DB::table('domains')->delete() reset. `sub_orgs` rows
 * DO leak across test methods within the same process (separate `tenant`
 * connection, not wrapped) — each method clears it first, same as sibling
 * suites.
 */
class SubOrgDomainAutoRegistrationTest extends TestCase
{
    use CreatesTenant, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Event::fake([TenantCreated::class, TenantDeleted::class]);
    }

    public function test_creating_a_suborg_registers_a_central_domain_row(): void
    {
        $tenant = $this->createTestTenant('acme');
        $tenant->update(['max_suborgs' => 1]);

        $tenant->run(function () use ($tenant) {
            DB::table('sub_orgs')->delete();

            $subOrg = SubOrg::create([
                'slug' => 'uae',
                'name_en' => 'UAE Branch',
                'status' => 'active',
            ]);

            $expectedHost = 'uae.acme.'.config('app.domain');
            $domain = Domain::query()->where('sub_org_id', $subOrg->id)->first();

            $this->assertNotNull($domain, 'SubOrgObserver::created() must register a central domains row');
            $this->assertSame($expectedHost, $domain->domain);
            $this->assertSame($tenant->id, $domain->tenant_id);
            $this->assertFalse((bool) $domain->is_primary, 'the nested host must never be marked canonical/primary');
        });
    }

    public function test_registered_domain_row_is_immediately_visible_to_the_reserved_label_guard(): void
    {
        $tenant = $this->createTestTenant('acme');
        $tenant->update(['max_suborgs' => 1]);

        $tenant->run(function () {
            DB::table('sub_orgs')->delete();

            SubOrg::create([
                'slug' => 'uae',
                'name_en' => 'UAE Branch',
                'status' => 'active',
            ]);
        });

        // Guard reads the central `domains` table only -- ties D8 -> D5, no
        // manual registration step needed for the guard to see the label.
        $this->assertTrue(ReservedLabelGuard::tenantSlugCollidesWithSuborg('uae'));
    }

    public function test_soft_deleting_a_suborg_removes_its_domain_row(): void
    {
        $tenant = $this->createTestTenant('acme');
        $tenant->update(['max_suborgs' => 1]);

        $tenant->run(function () {
            DB::table('sub_orgs')->delete();

            $subOrg = SubOrg::create([
                'slug' => 'uae',
                'name_en' => 'UAE Branch',
                'status' => 'active',
            ]);

            $this->assertNotNull(Domain::query()->where('sub_org_id', $subOrg->id)->first());

            $subOrg->delete(); // soft delete (SubOrg uses SoftDeletes)

            $this->assertTrue($subOrg->trashed());
            $this->assertNull(
                Domain::query()->where('sub_org_id', $subOrg->id)->first(),
                'a soft-deleted suborg must not keep its host registered/routable'
            );
        });
    }

    public function test_force_deleting_a_suborg_removes_its_domain_row(): void
    {
        $tenant = $this->createTestTenant('acme');
        $tenant->update(['max_suborgs' => 1]);

        $tenant->run(function () {
            DB::table('sub_orgs')->delete();

            $subOrg = SubOrg::create([
                'slug' => 'ktm',
                'name_en' => 'Kathmandu Branch',
                'status' => 'active',
            ]);

            $subOrgId = $subOrg->id;
            $subOrg->forceDelete();

            $this->assertNull(Domain::query()->where('sub_org_id', $subOrgId)->first());
        });
    }

    public function test_no_domain_row_leaks_for_the_wrong_tenant(): void
    {
        $acme = $this->createTestTenant('acme');
        $acme->update(['max_suborgs' => 1]);

        $acmeSubOrg = null;
        $acme->run(function () use (&$acmeSubOrg) {
            DB::table('sub_orgs')->delete();

            $acmeSubOrg = SubOrg::create([
                'slug' => 'uae',
                'name_en' => 'UAE Branch',
                'status' => 'active',
            ]);
        });

        $globex = $this->createTestTenant('globex');
        $globex->update(['max_suborgs' => 1]);

        $globexSubOrg = null;
        $globex->run(function () use (&$globexSubOrg) {
            DB::table('sub_orgs')->delete();

            $globexSubOrg = SubOrg::create([
                'slug' => 'ktm',
                'name_en' => 'Kathmandu Branch',
                'status' => 'active',
            ]);
        });

        $acmeDomain = Domain::query()->where('domain', 'uae.acme.'.config('app.domain'))->first();
        $globexDomain = Domain::query()->where('domain', 'ktm.globex.'.config('app.domain'))->first();

        $this->assertNotNull($acmeDomain, 'the acme suborg host must still exist after globex was provisioned');
        $this->assertSame('acme', $acmeDomain->tenant_id);
        $this->assertSame($acmeSubOrg->id, $acmeDomain->sub_org_id);

        $this->assertNotNull($globexDomain);
        $this->assertSame('globex', $globexDomain->tenant_id);
        $this->assertSame($globexSubOrg->id, $globexDomain->sub_org_id);

        $this->assertNotSame($acmeDomain->tenant_id, $globexDomain->tenant_id);
    }

    /**
     * Phase E review fix I-2 (defensive/belt+suspenders): TenantForm now
     * lowercases + tightens the slug format at save time, but a legacy tenant
     * row can still carry an uppercase/mixed-case `slug` (created before that
     * fix, or written directly to the DB). SubOrgObserver::created() must
     * strtolower() the tenant slug when building the nested host so the
     * result is still a valid, all-lowercase DNS label — otherwise the
     * wildcard-TLS provisioner (deploy/custom-domain/
     * provision-suborg-wildcard-tls.sh, whose slug regex requires lowercase)
     * would reject this tenant's suborg hosts forever.
     */
    public function test_domain_host_is_lowercase_even_for_a_legacy_uppercase_tenant_slug(): void
    {
        $tenant = $this->createTestTenant('ACME');
        $tenant->update(['max_suborgs' => 1]);

        $tenant->run(function () use ($tenant) {
            DB::table('sub_orgs')->delete();

            $subOrg = SubOrg::create([
                'slug' => 'uae',
                'name_en' => 'UAE Branch',
                'status' => 'active',
            ]);

            $expectedHost = 'uae.acme.'.config('app.domain');
            $domain = Domain::query()->where('sub_org_id', $subOrg->id)->first();

            $this->assertNotNull($domain);
            $this->assertSame($expectedHost, $domain->domain, 'the nested host must be lowercased even when the tenant slug is legacy-uppercase');
            $this->assertSame($tenant->id, $domain->tenant_id);
        });
    }
}
