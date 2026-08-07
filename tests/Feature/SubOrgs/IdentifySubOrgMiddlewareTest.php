<?php

namespace Tests\Feature\SubOrgs;

use App\Http\Middleware\IdentifySubOrg;
use App\Models\AppSetting;
use App\Models\Domain;
use App\Models\SubOrg;
use App\Models\Tenant;
use App\Support\Settings\Settings;
use App\Support\SubOrgs\SubOrgContext;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Stancl\Tenancy\Events\TenantCreated;
use Stancl\Tenancy\Events\TenantDeleted;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\Feature\Tenancy\CreatesTenant;
use Tests\TestCase;

/**
 * Task 9 (Sub-Organizations P0): `IdentifySubOrg` middleware.
 *
 * Runs AFTER stancl tenancy has booted (so `tenant()`/the tenant DB
 * connection are already active). It resolves the FULL request host against
 * the CENTRAL `domains` table (Task 3's `sub_org_id`); when that maps to a
 * suborg it loads the `SubOrg` row from the (already-active) tenant DB and
 * sets `SubOrgContext`. A master host (no matching domain row, or a matching
 * row with `sub_org_id = null`) leaves the context untouched — today's
 * behavior, unchanged.
 *
 * Mirrors the CreatesTenant + RefreshTwoDatabases idiom used by
 * SubOrgModelTest/AdminUserSubOrgTest for tenant setup, running assertions
 * inside `$tenant->run()` since that's what actually boots tenancy (the
 * middleware assumes it's already booted, exactly like it will be in the
 * real request pipeline after the tenancy-init middleware runs).
 *
 * Task 10 (Sub-Organizations P0) added SubOrgObserver::creating(), which
 * enforces tenants.max_suborgs (default 0 = suborgs disabled) at create
 * time. Methods here that create a SubOrg raise max_suborgs first — this
 * test is about host resolution, not the cap itself.
 *
 * Those methods also hard-delete `sub_orgs` before creating: $tenant->run()
 * opens a distinct stancl `tenant` DB connection that RefreshTwoDatabases's
 * transaction wrapping (only `[null, 'central']`) doesn't cover, so writes
 * commit for real and leak across test methods within the same process —
 * invisible until something counts rows tenant-wide, which SubOrgObserver
 * now does. See SubOrgModelTest for the same note.
 */
class IdentifySubOrgMiddlewareTest extends TestCase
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
        Settings::flushCache();
        parent::tearDown();
    }

    /**
     * Task D4: `IdentifySubOrg` now bails before touching `domains`/`sub_orgs`
     * unless the tenant's `suborgs` module is enabled. Every test below that
     * expects real host-based resolution must explicitly turn the module on
     * — mirrors ResolveSubOrgFromHeaderTest's identical helper + sector_id
     * null convention (suborgs is a specialty module, default_install=false,
     * and the test tenant DB never seeds the module_sector pivot for the
     * default 'cooperative' sector).
     */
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

    public function test_master_host_leaves_context_null(): void
    {
        $tenant = $this->createTestTenant();
        $tenant->update(['sector_id' => null]);

        $tenant->run(function () {
            $this->installSuborgsModule();

            // No central `domains` row at all for this host — exactly like
            // today's master hosts that were never given a sub_org_id.
            $request = Request::create('https://acme.fewaoms.com/');

            (new IdentifySubOrg())->handle($request, fn ($r) => response('ok'));

            $this->assertNull(current_sub_org());
        });
    }

    public function test_master_host_with_a_domain_row_but_null_sub_org_id_stays_master(): void
    {
        // The real-world zero-impact path: EVERY existing tenant has a central
        // `domains` row (created at tenant provisioning) whose `sub_org_id` is
        // null (Task 3's column is nullable + un-backfilled). The middleware
        // must treat "row found, sub_org_id null" identically to "no row" —
        // context stays null, request falls through unchanged.
        $tenant = $this->createTestTenant();
        $tenant->update(['sector_id' => null]);

        // Domain always targets the central connection; a null sub_org_id is
        // the default (column is nullable, no value passed).
        Domain::create([
            'tenant_id' => $tenant->id,
            'domain' => 'acme.fewaoms.com',
        ]);

        $tenant->run(function () {
            $this->installSuborgsModule();

            $request = Request::create('https://acme.fewaoms.com/');

            (new IdentifySubOrg())->handle($request, fn ($r) => response('ok'));

            $this->assertNull(current_sub_org());
        });
    }

    public function test_suborg_host_sets_context(): void
    {
        $tenant = $this->createTestTenant();
        $tenant->update(['max_suborgs' => 1, 'sector_id' => null]);

        $tenant->run(function () use ($tenant) {
            DB::table('sub_orgs')->delete();
            $this->installSuborgsModule();

            $suborg = SubOrg::create([
                'slug' => 'ktm',
                'name_en' => 'Kathmandu Branch',
                'status' => 'active',
            ]);

            $this->registerSubOrgDomain($tenant, 'ktm.acme.fewaoms.com', $suborg->id);

            $request = Request::create('https://ktm.acme.fewaoms.com/');

            (new IdentifySubOrg())->handle($request, fn ($r) => response('ok'));

            $this->assertNotNull(current_sub_org());
            $this->assertSame('ktm', current_sub_org()->slug);
        });
    }

    public function test_suspended_suborg_aborts_web_request_with_404(): void
    {
        $tenant = $this->createTestTenant();
        $tenant->update(['max_suborgs' => 1, 'sector_id' => null]);

        $tenant->run(function () use ($tenant) {
            DB::table('sub_orgs')->delete();
            $this->installSuborgsModule();

            $suborg = SubOrg::create([
                'slug' => 'pkr',
                'name_en' => 'Pokhara Branch',
                'status' => 'suspended',
            ]);

            $this->registerSubOrgDomain($tenant, 'pkr.acme.fewaoms.com', $suborg->id);

            $request = Request::create('https://pkr.acme.fewaoms.com/');

            $this->expectException(NotFoundHttpException::class);

            (new IdentifySubOrg())->handle($request, fn ($r) => response('ok'));
        });
    }

    public function test_suspended_suborg_aborts_api_request_with_403(): void
    {
        $tenant = $this->createTestTenant();
        $tenant->update(['max_suborgs' => 1, 'sector_id' => null]);

        $tenant->run(function () use ($tenant) {
            DB::table('sub_orgs')->delete();
            $this->installSuborgsModule();

            $suborg = SubOrg::create([
                'slug' => 'brt',
                'name_en' => 'Biratnagar Branch',
                'status' => 'suspended',
            ]);

            $this->registerSubOrgDomain($tenant, 'brt.acme.fewaoms.com', $suborg->id);

            $request = Request::create('https://brt.acme.fewaoms.com/api/v1/ping');
            $request->headers->set('Accept', 'application/json');

            $this->expectException(AccessDeniedHttpException::class);

            (new IdentifySubOrg())->handle($request, fn ($r) => response('ok'));
        });
    }

    // -----------------------------------------------------------------
    // Task D4: module-off short-circuit + central (tenant()===null) guard.
    // -----------------------------------------------------------------

    /**
     * The rollback-drill-critical assertion: with the `suborgs` module OFF,
     * even when a full-host `domains` row AND an active `SubOrg` exist for
     * this host (i.e. everything the resolver would need is present), the
     * middleware must bail BEFORE running any query against `domains` or
     * `sub_orgs` — not just "resolve to null via a slower path". Captures
     * every query the middleware runs via DB::listen and asserts none of
     * them touch either table.
     */
    public function test_module_off_is_zero_cost_even_with_a_live_suborg_domain_row(): void
    {
        $tenant = $this->createTestTenant();
        $tenant->update(['max_suborgs' => 1, 'sector_id' => null]);

        $tenant->run(function () use ($tenant) {
            DB::table('sub_orgs')->delete();
            $this->installSuborgsModule();

            $suborg = SubOrg::create([
                'slug' => 'uae',
                'name_en' => 'UAE Branch',
                'status' => 'active',
            ]);

            $this->registerSubOrgDomain($tenant, 'uae.acme.fewaoms.com', $suborg->id);

            $this->uninstallSuborgsModule();

            $queries = [];
            DB::listen(function ($query) use (&$queries) {
                $queries[] = $query->sql;
            });

            $request = Request::create('https://uae.acme.fewaoms.com/');

            (new IdentifySubOrg())->handle($request, fn ($r) => response('ok'));

            $this->assertNull(current_sub_org());

            $touchesDomainsOrSubOrgs = array_filter(
                $queries,
                fn (string $sql) => str_contains($sql, '`domains`') || str_contains($sql, '`sub_orgs`')
            );
            $this->assertSame(
                [],
                array_values($touchesDomainsOrSubOrgs),
                'IdentifySubOrg must not query domains/sub_orgs when the suborgs module is off: '.implode(' | ', $touchesDomainsOrSubOrgs)
            );
        });
    }

    /**
     * A true central (non-tenant) context — tenant() is null because no
     * tenancy was ever initialized, not merely "a tenant whose host didn't
     * match a domain row" (that's the master-host tests above). This is the
     * guard IdentifySubOrg already had before Phase D (kept, not new); D4's
     * job is to prove it composes correctly with the module-off gate and
     * still never touches sub_orgs (which doesn't even exist on the central
     * connection).
     */
    public function test_central_host_short_circuits_without_touching_sub_orgs(): void
    {
        $this->assertFalse(tenancy()->initialized);
        $this->assertNull(tenant());

        $queries = [];
        DB::listen(function ($query) use (&$queries) {
            $queries[] = $query->sql;
        });

        $request = Request::create('https://fewaoms.com/');

        (new IdentifySubOrg())->handle($request, fn ($r) => response('ok'));

        $this->assertNull(current_sub_org());

        $touchesSubOrgs = array_filter($queries, fn (string $sql) => str_contains($sql, '`sub_orgs`'));
        $this->assertSame([], array_values($touchesSubOrgs));
    }

    /**
     * Insert a central `domains` row mapping $host -> $subOrgId, mirroring
     * how DomainForm/DomainsPane create rows (tenant_id + domain, defaults
     * for is_primary/is_verified/ssl_status) plus Task 3's sub_org_id. The
     * `Domain` model always targets the central connection (stancl's
     * CentralConnection trait), so this write lands centrally regardless of
     * which tenant DB is currently active.
     */
    private function registerSubOrgDomain(Tenant $tenant, string $host, int $subOrgId): Domain
    {
        return Domain::create([
            'tenant_id' => $tenant->id,
            'domain' => $host,
            'sub_org_id' => $subOrgId,
        ]);
    }
}
