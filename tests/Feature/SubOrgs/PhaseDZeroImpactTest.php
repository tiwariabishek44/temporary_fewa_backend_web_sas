<?php

declare(strict_types=1);

namespace Tests\Feature\SubOrgs;

use App\Models\AppSetting;
use App\Models\Domain;
use App\Models\SubOrg;
use App\Models\Tenant;
use App\Support\Settings\Settings;
use App\Support\SubOrgs\SubOrgContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Stancl\Tenancy\Events\TenantCreated;
use Stancl\Tenancy\Events\TenantDeleted;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\Feature\Tenancy\CreatesTenant;
use Tests\TestCase;

/**
 * Task D11 (final, Sub-Orgs Phase D) — the zero-impact regression WRAP.
 *
 * Every individual Phase D task (D1/D2 nested-host resolver, D3 API wiring,
 * D4 module-off short-circuit, D9 cross-tenant safety) already has its own
 * targeted test. This class is the closing, consolidated proof that the
 * WHOLE stack — nested-host resolver + IdentifySubOrg + ResolveSubOrgFromHeader
 * — is zero-impact for every tenant that either (a) has the `suborgs` module
 * off, or (b) never created a sub-org at all: every existing host type
 * resolves EXACTLY as it did before Phase D shipped.
 *
 * Two things here are new relative to the existing per-task tests:
 *
 *   1. Tests 1-4 exercise the four canonical host types (plain subdomain,
 *      verified custom domain, central, unknown) side-by-side in ONE file,
 *      as the single source of truth for "Phase D changed nothing for a
 *      tenant that never touches suborgs" — mirroring
 *      tests/Feature/CustomDomain/* + NestedHostRoutingTest's regression
 *      rows, but scoped explicitly to the module-off/no-suborgs baseline.
 *
 *   2. Tests 5-6 prove `IdentifySubOrg`'s module-off short-circuit (task D4)
 *      holds over the FULL, real HTTP middleware pipeline (both the 'web'
 *      group via InitializeTenancyForWebRequests + the appended
 *      IdentifySubOrg, and the tenant-API group via routes/tenant.php's own
 *      copy) — not just the isolated `(new IdentifySubOrg())->handle(...)`
 *      unit-level invocation IdentifySubOrgMiddlewareTest already covers.
 *      Uses a MAXIMALLY degraded-looking setup (a live, active SubOrg +
 *      its auto-registered full-host `domains` row both still present, per
 *      SubOrgObserver::created() from task D8) with the module OFF, to
 *      match the SP1 rollback drill: "disable the module, confirm
 *      everything reverts" — the nested host still boots the PARENT
 *      tenant (that's the resolver's job, unconditional on module state),
 *      but NO query ever touches `sub_orgs`, over the real pipeline.
 *
 * Uses Laravel's test client `$this->get()`/`$this->getJson()`, which sets
 * the Host header from the URL and runs the ENTIRE real middleware pipeline
 * in-process — no DNS/TLS needed. Mirrors the CreatesTenant + RefreshTwoDatabases
 * idiom used throughout tests/Feature/SubOrgs (NestedHostRoutingTest,
 * CrossTenantFallbackGuardTest, IdentifySubOrgMiddlewareTest).
 */
class PhaseDZeroImpactTest extends TestCase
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
        SubOrgContext::clear();
        Settings::flushCache();
        parent::tearDown();
    }

    private function centralHost(): string
    {
        $hosts = (array) config('tenancy.central_domains', []);

        return $hosts[0] ?? 'oms.saas';
    }

    private function uninstallSuborgsModule(): void
    {
        AppSetting::query()->updateOrCreate(['key' => 'modules.suborgs'], ['value_bool' => false]);
        Settings::flushCache();
    }

    // -----------------------------------------------------------------
    // 1-4: the four canonical host types, module OFF / no suborgs ever
    // created — the baseline the overwhelming majority of existing
    // tenants sit in today. Every assertion here must read identically to
    // how it read before Phase D existed.
    // -----------------------------------------------------------------

    public function test_plain_subdomain_boots_tenant_unaffected_when_module_off(): void
    {
        $tenant = $this->createTestTenant('plainzero');
        $tenant->update(['sector_id' => null]);

        Domain::create([
            'tenant_id' => $tenant->id,
            'domain' => 'plainzero',
            'is_verified' => true,
            'ssl_status' => 'active',
        ]);

        $tenant->run(function () {
            $this->uninstallSuborgsModule();
            $this->assertFalse(Settings::isModuleEnabled('suborgs'));
        });

        $response = $this->get('http://plainzero.oms.saas/');

        $response->assertOk();
        $this->assertNull(current_sub_org());
    }

    public function test_verified_custom_domain_boots_tenant_unaffected_when_module_off(): void
    {
        $tenant = $this->createTestTenant('customzero');
        $tenant->update(['sector_id' => null]);

        Domain::create([
            'tenant_id' => $tenant->id,
            'domain' => 'club-zero.example.org',
            'is_primary' => true,
            'is_verified' => true,
            'ssl_status' => 'active',
        ]);

        $tenant->run(function () {
            $this->uninstallSuborgsModule();
        });

        $response = $this->get('http://club-zero.example.org/');

        $response->assertOk();
        $this->assertNull(current_sub_org());
    }

    public function test_central_host_unaffected_when_module_off(): void
    {
        $response = $this->get('http://'.$this->centralHost().'/');

        $response->assertOk();
        $this->assertNull(current_sub_org());
    }

    public function test_unknown_host_still_clean_404_when_module_off(): void
    {
        $response = $this->get('http://typo-zero.oms.saas/');

        $response->assertStatus(404);
        $response->assertSee('Organization not found');
        $this->assertNull(current_sub_org());
    }

    // -----------------------------------------------------------------
    // 5-6: full-pipeline, query-capturing proof that IdentifySubOrg is a
    // TRUE zero-cost no-op with the module off — even in the maximally
    // "everything is present" state (live active SubOrg + its
    // auto-registered full-host domains row).
    // -----------------------------------------------------------------

    /**
     * Seeds tenant "zerosotest" with an active sub-org "uae". SubOrgObserver::
     * created() (task D8, already shipped) auto-registers the full-host
     * central `domains` row uae.zerosotest.oms.saas -> tenant zerosotest the
     * moment the sub-org is created — no module install needed for that
     * (SubOrgObserver has no module gate, only the max_suborgs cap), so the
     * suborgs module is left OFF (default) throughout.
     */
    private function seedZerosotestWithLiveButInertUaeSuborg(): Tenant
    {
        $tenant = $this->createTestTenant('zerosotest');
        $tenant->update(['max_suborgs' => 1, 'sector_id' => null]);

        $tenant->run(function () {
            DB::table('sub_orgs')->delete();
            $this->uninstallSuborgsModule();

            SubOrg::create([
                'slug' => 'uae',
                'name_en' => 'UAE Branch',
                'status' => 'active',
            ]);
        });

        return $tenant;
    }

    public function test_identify_suborg_zero_cost_over_full_web_pipeline_with_live_suborg_present_and_module_off(): void
    {
        $this->seedZerosotestWithLiveButInertUaeSuborg();

        // Precondition: everything IdentifySubOrg would need IS present.
        $domain = Domain::query()->where('domain', 'uae.zerosotest.oms.saas')->first();
        $this->assertNotNull($domain);
        $this->assertNotNull($domain->sub_org_id);

        $queries = [];
        DB::listen(function ($query) use (&$queries) {
            $queries[] = $query->sql;
        });

        $response = $this->get('http://uae.zerosotest.oms.saas/');

        // The nested-host resolver (D1/D2) is unconditional on module state —
        // it still boots the PARENT tenant "zerosotest" (that's tenancy
        // identification, orthogonal to the suborgs module). Only the
        // sub-org CONTEXT is gated by IdentifySubOrg's D4 short-circuit.
        $response->assertOk();
        $this->assertNull(current_sub_org());

        $touchesSubOrgs = array_values(array_filter(
            $queries,
            fn (string $sql) => str_contains($sql, '`sub_orgs`')
        ));
        $this->assertSame(
            [],
            $touchesSubOrgs,
            'IdentifySubOrg must never query sub_orgs over the full web pipeline when the module is off: '.implode(' | ', $touchesSubOrgs)
        );
    }

    public function test_identify_suborg_zero_cost_over_full_api_pipeline_with_live_suborg_present_and_module_off(): void
    {
        $this->seedZerosotestWithLiveButInertUaeSuborg();

        $domain = Domain::query()->where('domain', 'uae.zerosotest.oms.saas')->first();
        $this->assertNotNull($domain);
        $this->assertNotNull($domain->sub_org_id);

        $queries = [];
        DB::listen(function ($query) use (&$queries) {
            $queries[] = $query->sql;
        });

        // Public, no-auth, no-module-gate endpoint (Site\TickerController) —
        // exercises the tenant-API middleware array (routes/tenant.php),
        // i.e. InitializeTenancyByNestedHost -> IdentifySubOrg ->
        // ResolveSubOrgFromHeader, without any incidental module dependency.
        $response = $this->getJson('http://uae.zerosotest.oms.saas/api/v1/site/ticker');

        $response->assertOk();
        $this->assertNull(current_sub_org());

        $touchesSubOrgs = array_values(array_filter(
            $queries,
            fn (string $sql) => str_contains($sql, '`sub_orgs`')
        ));
        $this->assertSame(
            [],
            $touchesSubOrgs,
            'IdentifySubOrg must never query sub_orgs over the full API pipeline when the module is off: '.implode(' | ', $touchesSubOrgs)
        );
    }
}
