<?php

declare(strict_types=1);

namespace Tests\Feature\SubOrgs;

use App\Http\Middleware\InitializeTenancyByNestedHost;
use App\Models\Domain;
use App\Models\SubOrg;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Stancl\Tenancy\Contracts\TenantCouldNotBeIdentifiedException;
use Stancl\Tenancy\Events\TenantCreated;
use Stancl\Tenancy\Events\TenantDeleted;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\Feature\Tenancy\CreatesTenant;
use Tests\TestCase;

/**
 * Task D1 (Sub-Orgs Phase D plan, docs/superpowers/plans/2026-07-06-suborgs-
 * phaseD-nested-host.md §2.1/§5): `InitializeTenancyByNestedHost` middleware.
 *
 * Tries an exact full-host match first (delegating to stancl's
 * InitializeTenancyByDomain), and only falls back to stancl's UNCHANGED
 * leftmost-label InitializeTenancyByDomainOrSubdomain when no full-host row
 * exists. Proves the behavior matrix from the plan: a nested sub-org host
 * boots the PARENT tenant (not the sub-org's own label), while custom
 * domains, plain subdomains, and unknown hosts behave EXACTLY as today.
 *
 * Mirrors the CreatesTenant + RefreshTwoDatabases idiom used throughout
 * tests/Feature/SubOrgs (see IdentifySubOrgMiddlewareTest/SubOrgDomainAuto-
 * RegistrationTest): sub_orgs lives in the tenant DB, so SubOrg::create()
 * must run inside $tenant->run(); domains is central and self-contained per
 * test via RefreshTwoDatabases's `[null, 'central']` transaction wrapping.
 * `$tenant->run()` initializes tenancy and reverts it (tenancy()->end()) by
 * the time it returns (stancl's TenantRun::run()), so the middleware call
 * that follows starts from a clean, un-initialized state exactly like a
 * fresh incoming request.
 */
class InitializeTenancyByNestedHostTest extends TestCase
{
    use CreatesTenant, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Event::fake([TenantCreated::class, TenantDeleted::class]);
        config(['app.domain' => 'oms.saas']);
    }

    protected function tearDown(): void
    {
        if (tenancy()->initialized) {
            tenancy()->end();
        }

        parent::tearDown();
    }

    private function middleware(): InitializeTenancyByNestedHost
    {
        return app(InitializeTenancyByNestedHost::class);
    }

    public function test_nested_suborg_host_boots_the_parent_tenant_not_the_suborg_label(): void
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

        // SubOrgObserver::created() (task D8, already shipped) auto-registered
        // the full-host row uae.sotest.oms.saas -> tenant sotest.
        $this->assertNotNull(
            Domain::query()->where('domain', 'uae.sotest.oms.saas')->first(),
            'precondition: the full-host row must exist for the exact-match path to have anything to match'
        );

        $request = Request::create('http://uae.sotest.oms.saas/');
        $this->middleware()->handle($request, fn ($r) => response('ok'));

        $this->assertTrue(tenancy()->initialized);
        $this->assertSame('sotest', tenant()->getTenantKey());
        $this->assertNotSame('uae', tenant()->getTenantKey());
    }

    public function test_custom_domain_full_host_row_resolves_unchanged(): void
    {
        $tenant = $this->createTestTenant('custt');

        Domain::create([
            'tenant_id' => $tenant->id,
            'domain' => 'club.example.org',
            'is_primary' => true,
            'is_verified' => true,
            'ssl_status' => 'active',
        ]);

        $request = Request::create('http://club.example.org/');
        $this->middleware()->handle($request, fn ($r) => response('ok'));

        $this->assertTrue(tenancy()->initialized);
        $this->assertSame('custt', tenant()->getTenantKey());
    }

    public function test_bare_label_subdomain_falls_back_to_stancl_unchanged(): void
    {
        $tenant = $this->createTestTenant('plainorg');

        Domain::create([
            'tenant_id' => $tenant->id,
            'domain' => 'plainorg',
        ]);

        $request = Request::create('http://plainorg.oms.saas/');
        $this->middleware()->handle($request, fn ($r) => response('ok'));

        $this->assertTrue(tenancy()->initialized);
        $this->assertSame('plainorg', tenant()->getTenantKey());
    }

    public function test_unknown_host_throws_tenant_could_not_be_identified(): void
    {
        $this->expectException(TenantCouldNotBeIdentifiedException::class);

        $request = Request::create('http://typo.oms.saas/');
        $this->middleware()->handle($request, fn ($r) => response('ok'));
    }

    public function test_idempotent_when_tenancy_already_initialized(): void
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

        $request = Request::create('http://uae.sotest.oms.saas/');

        // First pass boots tenancy.
        $this->middleware()->handle($request, fn ($r) => response('ok'));
        $this->assertSame('sotest', tenant()->getTenantKey());

        // Second pass for the SAME request must no-op (short-circuit on
        // tenancy()->initialized) rather than re-querying or throwing.
        $this->middleware()->handle($request, fn ($r) => response('ok'));
        $this->assertSame('sotest', tenant()->getTenantKey());
    }
}
