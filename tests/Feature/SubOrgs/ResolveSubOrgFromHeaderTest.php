<?php

namespace Tests\Feature\SubOrgs;

use App\Http\Middleware\IdentifySubOrg;
use App\Http\Middleware\ResolveSubOrgFromHeader;
use App\Models\AppSetting;
use App\Models\Domain;
use App\Models\SubOrg;
use App\Support\Settings\Settings;
use App\Support\SubOrgs\SubOrgContext;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Stancl\Tenancy\Events\TenantCreated;
use Stancl\Tenancy\Events\TenantDeleted;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\Feature\Tenancy\CreatesTenant;
use Tests\TestCase;

/**
 * Task 9 (Sub-Orgs SP1 Phase A): `ResolveSubOrgFromHeader` middleware.
 *
 * `IdentifySubOrg` (host-based) only runs on the 'web' middleware group --
 * the tenant API group never resolves a suborg from the request host, since
 * nested-host routing into the API group is Phase D. This middleware is the
 * interim dev/test hook: it reads an `X-Sub-Org` request header and, ONLY
 * when (a) the tenant's `suborgs` module is enabled AND (b) the header names
 * a real, ACTIVE `SubOrg` (matched by slug), sets `SubOrgContext` from it.
 * Every other case -- no header, module off, unknown slug, suspended suborg
 * -- must be a hard no-op so existing API callers see zero behavior change.
 *
 * Mirrors IdentifySubOrgMiddlewareTest's direct-invocation idiom (construct
 * the middleware, call handle() with a bare closure) inside $tenant->run(),
 * since that's what actually boots tenancy and makes the tenant DB
 * connection (sub_orgs, app_settings) active -- exactly the same
 * precondition the real tenant-api route group provides in production.
 */
class ResolveSubOrgFromHeaderTest extends TestCase
{
    use CreatesTenant, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Event::fake([TenantCreated::class, TenantDeleted::class]);
    }

    protected function tearDown(): void
    {
        SubOrgContext::clear();
        parent::tearDown();
    }

    private function installSuborgsModule(): void
    {
        AppSetting::query()->updateOrCreate(['key' => 'modules.suborgs'], ['value_bool' => true]);
        Settings::flushCache();
    }

    private function uninstallSuborgsModule(): void
    {
        AppSetting::query()->updateOrCreate(['key' => 'modules.suborgs'], ['value_bool' => false]);
        Settings::flushCache();
    }

    public function test_no_header_leaves_context_null(): void
    {
        $tenant = $this->createTestTenant();
        // Null the sector so Settings::isModuleEnabled('suborgs') gates on
        // install-state alone: suborgs is a specialty module (default_install
        // =false), and the test tenant DB never seeds the module_sector pivot
        // for the cooperative sector, so a sector'd tenant would fail the
        // sector gate here. A sector-less tenant is the documented fallback
        // (Settings::isModuleEnabled: "No sector assigned -> don't sector-
        // gate"). Mirrors how the P0 admin HTTP-smokes enable the module.
        $tenant->update(['max_suborgs' => 1, 'sector_id' => null]);

        $tenant->run(function () {
            $this->installSuborgsModule();

            $request = Request::create('/api/v1/news');

            (new ResolveSubOrgFromHeader)->handle($request, fn ($r) => response('ok'));

            $this->assertNull(current_sub_org());
        });
    }

    public function test_header_ignored_when_module_off(): void
    {
        $tenant = $this->createTestTenant();
        // Null the sector so Settings::isModuleEnabled('suborgs') gates on
        // install-state alone: suborgs is a specialty module (default_install
        // =false), and the test tenant DB never seeds the module_sector pivot
        // for the cooperative sector, so a sector'd tenant would fail the
        // sector gate here. A sector-less tenant is the documented fallback
        // (Settings::isModuleEnabled: "No sector assigned -> don't sector-
        // gate"). Mirrors how the P0 admin HTTP-smokes enable the module.
        $tenant->update(['max_suborgs' => 1, 'sector_id' => null]);

        $tenant->run(function () {
            DB::table('sub_orgs')->delete();
            $this->uninstallSuborgsModule();

            SubOrg::create(['slug' => 'uae', 'name_en' => 'UAE', 'status' => 'active']);

            $request = Request::create('/api/v1/news');
            $request->headers->set('X-Sub-Org', 'uae');

            (new ResolveSubOrgFromHeader)->handle($request, fn ($r) => response('ok'));

            $this->assertNull(current_sub_org());
        });
    }

    public function test_header_with_active_suborg_slug_sets_context_when_module_on(): void
    {
        $tenant = $this->createTestTenant();
        // Null the sector so Settings::isModuleEnabled('suborgs') gates on
        // install-state alone: suborgs is a specialty module (default_install
        // =false), and the test tenant DB never seeds the module_sector pivot
        // for the cooperative sector, so a sector'd tenant would fail the
        // sector gate here. A sector-less tenant is the documented fallback
        // (Settings::isModuleEnabled: "No sector assigned -> don't sector-
        // gate"). Mirrors how the P0 admin HTTP-smokes enable the module.
        $tenant->update(['max_suborgs' => 1, 'sector_id' => null]);

        $tenant->run(function () {
            DB::table('sub_orgs')->delete();
            $this->installSuborgsModule();

            $uae = SubOrg::create(['slug' => 'uae', 'name_en' => 'UAE', 'status' => 'active']);

            $request = Request::create('/api/v1/news');
            $request->headers->set('X-Sub-Org', 'uae');

            (new ResolveSubOrgFromHeader)->handle($request, fn ($r) => response('ok'));

            $this->assertNotNull(current_sub_org());
            $this->assertSame($uae->id, current_sub_org()->id);
        });
    }

    public function test_unknown_slug_in_header_is_ignored(): void
    {
        $tenant = $this->createTestTenant();
        // Null the sector so Settings::isModuleEnabled('suborgs') gates on
        // install-state alone: suborgs is a specialty module (default_install
        // =false), and the test tenant DB never seeds the module_sector pivot
        // for the cooperative sector, so a sector'd tenant would fail the
        // sector gate here. A sector-less tenant is the documented fallback
        // (Settings::isModuleEnabled: "No sector assigned -> don't sector-
        // gate"). Mirrors how the P0 admin HTTP-smokes enable the module.
        $tenant->update(['max_suborgs' => 1, 'sector_id' => null]);

        $tenant->run(function () {
            DB::table('sub_orgs')->delete();
            $this->installSuborgsModule();

            $request = Request::create('/api/v1/news');
            $request->headers->set('X-Sub-Org', 'does-not-exist');

            (new ResolveSubOrgFromHeader)->handle($request, fn ($r) => response('ok'));

            $this->assertNull(current_sub_org());
        });
    }

    public function test_suspended_suborg_in_header_is_ignored(): void
    {
        $tenant = $this->createTestTenant();
        // Null the sector so Settings::isModuleEnabled('suborgs') gates on
        // install-state alone: suborgs is a specialty module (default_install
        // =false), and the test tenant DB never seeds the module_sector pivot
        // for the cooperative sector, so a sector'd tenant would fail the
        // sector gate here. A sector-less tenant is the documented fallback
        // (Settings::isModuleEnabled: "No sector assigned -> don't sector-
        // gate"). Mirrors how the P0 admin HTTP-smokes enable the module.
        $tenant->update(['max_suborgs' => 1, 'sector_id' => null]);

        $tenant->run(function () {
            DB::table('sub_orgs')->delete();
            $this->installSuborgsModule();

            SubOrg::create(['slug' => 'pkr', 'name_en' => 'Pokhara', 'status' => 'suspended']);

            $request = Request::create('/api/v1/news');
            $request->headers->set('X-Sub-Org', 'pkr');

            (new ResolveSubOrgFromHeader)->handle($request, fn ($r) => response('ok'));

            $this->assertNull(current_sub_org());
        });
    }

    /**
     * Phase D task D3 composition fix: `IdentifySubOrg` now always runs
     * immediately BEFORE this middleware on the tenant-API group, and it is
     * the one that provides the "reset first" worker-leak protection (it
     * resets on EVERY request, not just header-bearing ones). This
     * middleware must therefore NOT also reset unconditionally -- if it did,
     * it would silently wipe out every host-resolved sub-org on any API
     * request that doesn't also send the header, making D3's host-based
     * resolution a no-op for the common case. So: an already-set context
     * (simulating IdentifySubOrg having just resolved one from the host) is
     * left completely untouched when this request sends no header.
     *
     * (Superseded the old "resets a previously set context when no header"
     * expectation from before IdentifySubOrg was wired into this group --
     * that reset is now IdentifySubOrg's job, exercised by
     * IdentifySubOrgMiddlewareTest + ApiNestedHostSubOrgTest.)
     */
    public function test_no_header_leaves_an_already_resolved_context_untouched(): void
    {
        $tenant = $this->createTestTenant();
        // Null the sector so Settings::isModuleEnabled('suborgs') gates on
        // install-state alone: suborgs is a specialty module (default_install
        // =false), and the test tenant DB never seeds the module_sector pivot
        // for the cooperative sector, so a sector'd tenant would fail the
        // sector gate here. A sector-less tenant is the documented fallback
        // (Settings::isModuleEnabled: "No sector assigned -> don't sector-
        // gate"). Mirrors how the P0 admin HTTP-smokes enable the module.
        $tenant->update(['max_suborgs' => 1, 'sector_id' => null]);

        $tenant->run(function () {
            DB::table('sub_orgs')->delete();
            $this->installSuborgsModule();

            $uae = SubOrg::create(['slug' => 'uae', 'name_en' => 'UAE', 'status' => 'active']);
            SubOrgContext::set($uae);
            $this->assertNotNull(current_sub_org());

            $request = Request::create('/api/v1/news');

            (new ResolveSubOrgFromHeader)->handle($request, fn ($r) => response('ok'));

            $this->assertNotNull(current_sub_org());
            $this->assertSame($uae->id, current_sub_org()->id);
        });
    }

    /**
     * The header still OVERRIDES a host-resolved context when present --
     * proves the two middlewares compose correctly end-to-end (not just
     * ResolveSubOrgFromHeader in isolation): call IdentifySubOrg first
     * (as the tenant-API group now does, task D3) to simulate the host
     * resolving one sub-org, then ResolveSubOrgFromHeader with a header
     * naming a DIFFERENT active sub-org -- the header wins.
     */
    public function test_header_overrides_a_host_resolved_context(): void
    {
        $tenant = $this->createTestTenant('acme');
        $tenant->update(['max_suborgs' => 2, 'sector_id' => null]);

        $tenant->run(function () use ($tenant) {
            DB::table('sub_orgs')->delete();
            $this->installSuborgsModule();

            $uae = SubOrg::create(['slug' => 'uae', 'name_en' => 'UAE', 'status' => 'active']);
            $jpn = SubOrg::create(['slug' => 'jpn', 'name_en' => 'Japan', 'status' => 'active']);

            Domain::create([
                'tenant_id' => $tenant->id,
                'domain' => 'uae.acme.fewaoms.com',
                'sub_org_id' => $uae->id,
            ]);

            $request = Request::create('https://uae.acme.fewaoms.com/api/v1/news');
            $request->headers->set('X-Sub-Org', 'jpn');

            (new IdentifySubOrg)->handle($request, function ($r) use ($request) {
                return (new ResolveSubOrgFromHeader)->handle($request, fn ($r) => response('ok'));
            });

            $this->assertNotNull(current_sub_org());
            $this->assertSame($jpn->id, current_sub_org()->id);
        });
    }
}
