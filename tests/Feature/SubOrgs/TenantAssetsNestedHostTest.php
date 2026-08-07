<?php

declare(strict_types=1);

namespace Tests\Feature\SubOrgs;

use App\Http\Middleware\InitializeTenancyByNestedHost;
use App\Models\Domain;
use App\Models\SubOrg;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Stancl\Tenancy\Controllers\TenantAssetsController;
use Stancl\Tenancy\Events\TenantCreated;
use Stancl\Tenancy\Events\TenantDeleted;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\Feature\Tenancy\CreatesTenant;
use Tests\TestCase;

/**
 * Security-review fix #2 (Sub-Orgs Phase D pre-merge hardening): a THIRD
 * tenant-identification call site, missed by tasks D2/D3 (which swapped the
 * web and API tenant route groups onto `InitializeTenancyByNestedHost`).
 *
 * `TenancyServiceProvider::boot()` points stancl's `TenantAssetsController`
 * (the `/tenancy/assets/{path}` route) at whatever class is assigned to its
 * static `$tenancyMiddleware` property. Before this fix that was still
 * `InitializeTenancyByDomainOrSubdomain` -- stancl's raw leftmost-label
 * matcher -- so a nested sub-org host on the asset route (e.g.
 * `uae.sotest.oms.saas/tenancy/assets/...`) would misresolve to a top-level
 * tenant "uae" (or throw, since no such tenant exists) instead of booting
 * the PARENT tenant "sotest", exactly the bug class `InitializeTenancyBy-
 * NestedHost` (task D1) exists to close.
 *
 * Mirrors the CreatesTenant + RefreshTwoDatabases + Request::create idiom
 * used by InitializeTenancyByNestedHostTest, but exercises the actual class
 * reference the controller resolves at request time (`TenantAssetsController
 * ::$tenancyMiddleware`) rather than a hardcoded import, so this test fails
 * if the provider wiring regresses even if the middleware class itself is
 * untouched.
 */
class TenantAssetsNestedHostTest extends TestCase
{
    use CreatesTenant, RefreshDatabase;

    protected $connectionsToTransact = ['mysql', 'central'];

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

    public function test_asset_route_tenancy_middleware_is_the_nested_host_wrapper(): void
    {
        $this->assertSame(
            InitializeTenancyByNestedHost::class,
            TenantAssetsController::$tenancyMiddleware,
            'TenancyServiceProvider::boot() must point the tenant-asset route at the nested-host-aware '.
            'middleware, consistent with the web and API tenant route groups (tasks D2/D3).'
        );
    }

    public function test_nested_suborg_host_resolves_the_parent_tenant_on_the_asset_middleware(): void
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

        $this->assertNotNull(
            Domain::query()->where('domain', 'uae.sotest.oms.saas')->first(),
            'precondition: the full-host row must exist for the exact-match path to have anything to match'
        );

        $request = Request::create('http://uae.sotest.oms.saas/tenancy/assets/probe.txt');

        // Exercise the EXACT class assigned to the controller's tenancy
        // middleware -- this is what actually decides tenancy on the real
        // /tenancy/assets/{path} route, not just "some middleware that
        // behaves the same".
        app(TenantAssetsController::$tenancyMiddleware)->handle($request, fn ($r) => response('ok'));

        $this->assertTrue(tenancy()->initialized);
        $this->assertSame('sotest', tenant()->getTenantKey());
        $this->assertNotSame('uae', tenant()->getTenantKey());
    }
}
