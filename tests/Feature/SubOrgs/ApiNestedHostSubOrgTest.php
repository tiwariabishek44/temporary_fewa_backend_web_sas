<?php

declare(strict_types=1);

namespace Tests\Feature\SubOrgs;

use App\Models\AppSetting;
use App\Models\Domain;
use App\Models\News;
use App\Models\SubOrg;
use App\Models\Tenant;
use App\Support\Settings\Settings;
use App\Support\SubOrgs\SubOrgContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Testing\TestResponse;
use Stancl\Tenancy\Events\TenantCreated;
use Stancl\Tenancy\Events\TenantDeleted;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\Feature\Tenancy\CreatesTenant;
use Tests\TestCase;

/**
 * Task D3 (Sub-Orgs Phase D plan, docs/superpowers/plans/2026-07-06-suborgs-
 * phaseD-nested-host.md §5 "D3"): full HTTP proof that `IdentifySubOrg` is
 * now wired into the tenant-API middleware group (`routes/tenant.php`), not
 * just the 'web' group -- i.e. a real suborg viewer is resolved for API
 * requests via the nested host, with no `X-Sub-Org` header needed.
 *
 * Uses Laravel's test client `$this->getJson('http://<host>/...')`, which
 * sets the Host header from the URL and runs the ENTIRE real middleware
 * pipeline in-process -- no DNS/TLS needed. Mirrors NestedHostRoutingTest's
 * (D1/D2) idiom, but drives an actual `/api/v1/news` request and asserts a
 * SCOPED PAYLOAD DIFFERENCE (per the plan's own suggested proof) rather than
 * introspecting `current_sub_org()` directly, since a real HTTP round trip
 * can't peek into the static context holder mid-request -- the response body
 * IS the observable effect of `IdentifySubOrg` having set it.
 *
 * News' default sharing policy (config('suborgs.sharing_defaults.news')) is
 * master_to_suborg=allow, suborg_to_suborg=deny: a suborg viewer sees master
 * (broadcast) rows plus its OWN rows, but never a sibling suborg's rows. That
 * three-way split is exactly what distinguishes "the UAE suborg viewer was
 * resolved" from "no scoping happened" in the assertions below.
 */
class ApiNestedHostSubOrgTest extends TestCase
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

    private function installSuborgsModule(): void
    {
        AppSetting::query()->updateOrCreate(['key' => 'modules.suborgs'], ['value_bool' => true]);
        Settings::flushCache();
    }

    /**
     * Tenant "sotest" with a bare-label primary domain (so the plain
     * "sotest.oms.saas" host still resolves to it with NO suborg context --
     * the master API host) plus two active sub-orgs, "uae" and "jpn".
     * SubOrgObserver::created() (task D8, already shipped) auto-registers
     * the full-host central `domains` rows uae.sotest.oms.saas /
     * jpn.sotest.oms.saas -> tenant sotest the moment each sub-org is
     * created -- no manual domain wiring needed for the nested hosts.
     */
    private function seedTenantWithUaeAndJapanNews(): Tenant
    {
        $tenant = $this->createTestTenant('sotest');
        $tenant->update(['max_suborgs' => 5, 'sector_id' => null]);

        Domain::create([
            'tenant_id' => $tenant->id,
            'domain' => 'sotest',
            'is_primary' => true,
            'is_verified' => true,
            'ssl_status' => 'active',
        ]);

        $tenant->run(function () {
            DB::table('sub_orgs')->delete();
            News::withoutGlobalScopes()->delete();
            $this->installSuborgsModule();

            $uae = SubOrg::create(['slug' => 'uae', 'name_en' => 'UAE', 'status' => 'active']);
            $jpn = SubOrg::create(['slug' => 'jpn', 'name_en' => 'Japan', 'status' => 'active']);

            News::factory()->published()->create([
                'sub_org_id' => null,
                'title_en' => 'Master API News',
            ]);
            News::factory()->published()->create([
                'sub_org_id' => $uae->id,
                'title_en' => 'UAE Branch API News',
            ]);
            News::factory()->published()->create([
                'sub_org_id' => $jpn->id,
                'title_en' => 'Japan Private API News',
            ]);
        });

        return $tenant;
    }

    private function titlesFrom(TestResponse $response): array
    {
        return collect($response->json('data.items'))->pluck('title')->all();
    }

    public function test_nested_api_host_resolves_current_sub_org_and_scopes_content(): void
    {
        $this->seedTenantWithUaeAndJapanNews();

        $response = $this->getJson('http://uae.sotest.oms.saas/api/v1/news');

        $response->assertOk();
        $titles = $this->titlesFrom($response);

        $this->assertContains('Master API News', $titles);
        $this->assertContains('UAE Branch API News', $titles);
        $this->assertNotContains('Japan Private API News', $titles);
    }

    public function test_master_api_host_leaves_context_null_and_sees_every_owner(): void
    {
        $this->seedTenantWithUaeAndJapanNews();

        $response = $this->getJson('http://sotest.oms.saas/api/v1/news');

        $response->assertOk();
        $titles = $this->titlesFrom($response);

        // No suborg mapping for this host -> current_sub_org() stays null ->
        // SubOrgScope is a no-op -> every owner's row is visible, unscoped.
        $this->assertContains('Master API News', $titles);
        $this->assertContains('UAE Branch API News', $titles);
        $this->assertContains('Japan Private API News', $titles);
    }

    /**
     * Regression: the existing `X-Sub-Org` header path (Phase A, task 9)
     * still works after wiring IdentifySubOrg into the same group -- driven
     * against the MASTER host (no nested-host suborg mapping) so the header
     * is unambiguously what resolves the sub-org here.
     */
    public function test_x_sub_org_header_still_resolves_suborg_on_master_host(): void
    {
        $this->seedTenantWithUaeAndJapanNews();

        $response = $this->withHeaders(['X-Sub-Org' => 'uae'])
            ->getJson('http://sotest.oms.saas/api/v1/news');

        $response->assertOk();
        $titles = $this->titlesFrom($response);

        $this->assertContains('Master API News', $titles);
        $this->assertContains('UAE Branch API News', $titles);
        $this->assertNotContains('Japan Private API News', $titles);
    }

    /**
     * Regression: the header still OVERRIDES the host-resolved suborg when
     * both are present on the same request (nested UAE host + header naming
     * the Japan suborg) -- proves ResolveSubOrgFromHeader's composition fix
     * (see its docblock) holds end-to-end, not just at the unit level
     * (ResolveSubOrgFromHeaderTest::test_header_overrides_a_host_resolved_context).
     */
    public function test_header_overrides_nested_host_resolution_end_to_end(): void
    {
        $this->seedTenantWithUaeAndJapanNews();

        $response = $this->withHeaders(['X-Sub-Org' => 'jpn'])
            ->getJson('http://uae.sotest.oms.saas/api/v1/news');

        $response->assertOk();
        $titles = $this->titlesFrom($response);

        $this->assertContains('Master API News', $titles);
        $this->assertContains('Japan Private API News', $titles);
        $this->assertNotContains('UAE Branch API News', $titles);
    }
}
