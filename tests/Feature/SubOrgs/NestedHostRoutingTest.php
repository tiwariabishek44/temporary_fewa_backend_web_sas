<?php

declare(strict_types=1);

namespace Tests\Feature\SubOrgs;

use App\Http\Middleware\InitializeTenancyForWebRequests;
use App\Models\Domain;
use App\Models\SubOrg;
use App\Models\Tenant;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Stancl\Tenancy\Events\TenantCreated;
use Stancl\Tenancy\Events\TenantDeleted;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\Feature\Tenancy\CreatesTenant;
use Tests\TestCase;

/**
 * Task D2 (Sub-Orgs Phase D plan, docs/superpowers/plans/2026-07-06-suborgs-
 * phaseD-nested-host.md §2.2/§5): full HTTP proof that
 * `InitializeTenancyByNestedHost` is wired into BOTH web call sites that used
 * to run stancl's `InitializeTenancyByDomainOrSubdomain` directly:
 *
 *   1. `InitializeTenancyForWebRequests` — prepended to the global `web`
 *      middleware group (bootstrap/app.php), runs FIRST for every request.
 *   2. `routes/tenant.php`'s own copy — attached directly to the tenant-web
 *      route group, runs SECOND (no-ops once site 1 already booted tenancy).
 *
 * Patching only one site is the #1 implementation footgun called out in the
 * plan (§6 risk 2): the unpatched site would still leftmost-label-match a
 * nested sub-org host to the WRONG "tenant" (the sub-org's own slug). The
 * `test_second_call_site_alone_resolves_nested_host` test below isolates site
 * 2 by disabling site 1 (`withoutMiddleware`), so it fails if routes/tenant.php
 * were left unpatched even though the full end-to-end request (both sites
 * active) would otherwise mask that gap -- site 1 succeeding first would make
 * site 2's no-op (`tenancy()->initialized` guard) hide a still-buggy site 2.
 *
 * Uses Laravel's test client `$this->get('http://<host>/...')`, which sets
 * the Host header from the URL and runs the ENTIRE real middleware pipeline
 * in-process -- no DNS/TLS needed. Mirrors the existing
 * tests/Feature/CustomDomain/* + tests/Feature/Tenancy/UnidentifiedTenant404Test
 * pattern for host-based routing.
 */
class NestedHostRoutingTest extends TestCase
{
    use CreatesTenant, RefreshDatabase;

    protected $connectionsToTransact = ['mysql', 'central'];

    protected function setUp(): void
    {
        parent::setUp();
        Event::fake([TenantCreated::class, TenantDeleted::class]);
        config(['app.domain' => 'oms.saas']);
    }

    private function centralHost(): string
    {
        $hosts = (array) config('tenancy.central_domains', []);

        return $hosts[0] ?? 'oms.saas';
    }

    /**
     * Registers tenant "sotest" + an active sub-org "uae". SubOrgObserver::
     * created() (task D8, already shipped) auto-registers the full-host
     * central `domains` row uae.sotest.oms.saas -> tenant sotest the moment
     * the sub-org is created.
     */
    private function seedSotestWithUaeSuborg(): Tenant
    {
        $tenant = $this->createTestTenant('sotest');
        $tenant->update(['max_suborgs' => 1]);

        $tenant->run(function () {
            DB::table('sub_orgs')->delete();

            SubOrg::create([
                'slug' => 'uae',
                'name_en' => 'UAE Branch',
                'status' => 'active',
            ]);
        });

        return $tenant;
    }

    public function test_nested_host_boots_parent_tenant_end_to_end(): void
    {
        $this->seedSotestWithUaeSuborg();

        // Precondition: the full-host row exists, registered under the
        // PARENT tenant "sotest", not a top-level tenant "uae".
        $domain = Domain::query()->where('domain', 'uae.sotest.oms.saas')->first();
        $this->assertNotNull($domain);
        $this->assertSame('sotest', $domain->tenant_id);

        $response = $this->get('http://uae.sotest.oms.saas/');

        // Old (buggy) behavior would leftmost-label-match "uae" -- no such
        // top-level tenant exists, so it would 404. Correct behavior boots
        // the parent tenant "sotest" and serves its home page.
        $response->assertOk();
    }

    public function test_plain_tenant_subdomain_still_resolves_unaffected(): void
    {
        // Regression: a bare subdomain tenant (no nested sub-org involved at
        // all) must resolve exactly as it did before this middleware existed.
        $tenant = $this->createTestTenant('ncdaplain');

        Domain::create([
            'tenant_id' => $tenant->id,
            'domain' => 'ncdaplain',
            'is_verified' => true,
            'ssl_status' => 'active',
        ]);

        $response = $this->get('http://ncdaplain.oms.saas/');

        $response->assertOk();
    }

    public function test_verified_custom_domain_still_resolves_unaffected(): void
    {
        // Regression: a verified custom domain was already a full-host row
        // and already resolved via exact match -- unchanged by this task.
        $tenant = $this->createTestTenant('customt');

        Domain::create([
            'tenant_id' => $tenant->id,
            'domain' => 'club.example.org',
            'is_primary' => true,
            'is_verified' => true,
            'ssl_status' => 'active',
        ]);

        $response = $this->get('http://club.example.org/');

        $response->assertOk();
    }

    public function test_central_host_is_never_hijacked(): void
    {
        $response = $this->get('http://'.$this->centralHost().'/');

        $response->assertOk();
    }

    public function test_unknown_host_returns_clean_404(): void
    {
        $response = $this->get('http://typo.oms.saas/');

        $response->assertStatus(404);
        $response->assertSee('Organization not found');
    }

    /**
     * THE FOOTGUN GUARD: disable InitializeTenancyForWebRequests (call site
     * 1) so the ONLY tenancy-identification middleware left in the pipeline
     * is routes/tenant.php's own copy (call site 2). If that copy were still
     * stancl's raw InitializeTenancyByDomainOrSubdomain (unpatched), it would
     * leftmost-label-match "uae" -- no top-level tenant "uae" exists in this
     * test, so DomainTenantResolver would throw
     * TenantCouldNotBeIdentifiedOnDomainException and the response would be a
     * 404, NOT the 200 asserted below.
     */
    public function test_second_call_site_alone_resolves_nested_host(): void
    {
        $this->seedSotestWithUaeSuborg();

        $this->withoutMiddleware(InitializeTenancyForWebRequests::class);

        $response = $this->get('http://uae.sotest.oms.saas/');

        $response->assertOk();
    }
}
