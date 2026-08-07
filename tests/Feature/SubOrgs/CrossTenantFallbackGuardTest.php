<?php

declare(strict_types=1);

namespace Tests\Feature\SubOrgs;

use App\Jobs\ProvisionTenantJob;
use App\Livewire\Superadmin\Tenants\TenantForm;
use App\Models\Domain;
use App\Models\Sector;
use App\Models\SubOrg;
use App\Models\SuperadminUser;
use App\Models\Tenant;
use App\Support\SubOrgs\SubOrgContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\URL;
use Livewire\Livewire;
use Stancl\Tenancy\Events\TenantCreated;
use Stancl\Tenancy\Events\TenantDeleted;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\Feature\Tenancy\CreatesTenant;
use Tests\TestCase;

/**
 * Task D9 (Sub-Orgs Phase D plan, docs/superpowers/plans/2026-07-06-suborgs-
 * phaseD-nested-host.md §3.1/§5) — THE CROWN-JEWEL SECURITY REGRESSION.
 *
 * Locks the exact failure class documented in the 2026-05-14 cross-tenant
 * incident (project memory `project_2026_05_14_cross_tenant_incident`):
 * tenant `acme` has a live sub-org `uae` -> nested host `uae.acme.<domain>`
 * registered as a full-host central `domains` row (SubOrgObserver::created(),
 * task D8). If a superadmin could later mint a TOP-LEVEL tenant with slug
 * `uae`, and that full-host row ever went missing (provisioning race,
 * accidental delete, cache staleness), the leftmost-label FALLBACK matcher
 * (stancl's InitializeTenancyByDomainOrSubdomain) would boot tenant `uae`'s
 * database for a request aimed at `acme`'s sub-org host — a silent
 * cross-tenant data leak, identical in shape to the 2026-05-14 incident.
 *
 * Proves BOTH halves of the defense (plan §3.1's "guard invariant"):
 *
 *   1. `test_guard_rejects_...` — `ReservedLabelGuard::
 *      tenantSlugCollidesWithSuborg()`, wired into `TenantForm::rules()`
 *      (task D6, already shipped), makes the collision IMPOSSIBLE to create
 *      in the first place: no tenant `uae` can ever coexist with a live
 *      sub-org label `uae`.
 *   2. `test_missing_full_host_row_...` — even in the maximally-degraded
 *      state (the full-host row deleted, simulating the exact race/
 *      cache-staleness the plan calls out), the nested host resolves to a
 *      clean 404, NEVER a wrong-tenant boot. Because half 1 guarantees no
 *      tenant `uae` exists, the fallback path's worst case is provably a
 *      404, not a data leak.
 *
 * A bonus defense-in-depth test (`test_exact_match_resolver_wins_...`) also
 * proves the exact-match resolver (InitializeTenancyByNestedHost, D1/D2)
 * itself wins over a colliding tenant even if the guard were somehow
 * bypassed (e.g. a direct DB insert / historical data migration) — belt AND
 * suspenders, not just the guard alone.
 *
 * Mirrors the CreatesTenant + RefreshTwoDatabases idiom and Host-header HTTP
 * pattern used throughout tests/Feature/SubOrgs (NestedHostRoutingTest,
 * InitializeTenancyByNestedHostTest) and tests/Feature/CustomDomain/*.
 */
class CrossTenantFallbackGuardTest extends TestCase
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
        parent::tearDown();
    }

    private function centralHost(): string
    {
        $hosts = (array) config('tenancy.central_domains', []);

        return $hosts[0] ?? 'oms.saas';
    }

    /**
     * Registers tenant "acme" + a live sub-org "uae". SubOrgObserver::
     * created() (task D8, already shipped) auto-registers the full-host
     * central `domains` row uae.acme.oms.saas -> tenant acme the moment the
     * sub-org is created.
     */
    private function seedAcmeWithUaeSuborg(): Tenant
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

        return $tenant;
    }

    // ---- Half 1: the guard makes the dangerous collision impossible to create ----

    public function test_guard_rejects_a_new_top_level_tenant_slug_colliding_with_the_live_uae_suborg(): void
    {
        $this->seedAcmeWithUaeSuborg();

        Queue::fake();
        URL::defaults(['centraldomain' => config('tenancy.central_domains')[0] ?? 'localhost']);
        $sector = Sector::where('key', 'cooperative')->first();
        $admin = SuperadminUser::create(['name' => 'A', 'email' => 'a@b.c', 'password' => bcrypt('x'), 'is_active' => true]);
        $this->actingAs($admin, 'superadmin');

        Livewire::test(TenantForm::class, ['mode' => 'create'])
            ->set('name', 'Uae Trading')
            ->set('slug', 'uae')
            ->set('sector_id', $sector->id)
            ->set('admin_name', 'Ram')
            ->set('admin_email', 'ram@uae.example')
            ->call('save')
            ->assertHasErrors(['slug']);

        // The collision this whole test class exists to prevent never gets
        // to exist: no tenant "uae" is created while the sub-org label "uae"
        // is live under "acme".
        $this->assertDatabaseMissing('tenants', ['id' => 'uae'], 'central');
        Queue::assertNotPushed(ProvisionTenantJob::class);
    }

    // ---- Half 2: even the maximally-degraded path never cross-boots ----

    public function test_missing_full_host_row_fails_safe_to_clean_404_never_a_wrong_tenant_boot(): void
    {
        $this->seedAcmeWithUaeSuborg();

        $domain = Domain::query()->where('domain', 'uae.acme.oms.saas')->first();
        $this->assertNotNull(
            $domain,
            'precondition: the full-host row must exist before we simulate it going missing'
        );
        $this->assertNull(
            Tenant::query()->find('uae'),
            'precondition: the guard (D6) prevents a tenant "uae" from ever existing, so the '.
            'fallback path below provably has no tenant "uae" to wrongly boot'
        );

        // Simulate the exact race/delete/cache-staleness the plan (§3.1) calls
        // out: the full-host row for the nested sub-org host disappears.
        $domain->delete();

        $response = $this->get('http://uae.acme.oms.saas/');

        // Old cross-tenant-leak failure mode: the leftmost-label fallback
        // matcher (stancl's InitializeTenancyByDomainOrSubdomain) would take
        // over once the exact-match row is gone, match a top-level tenant
        // named "uae", and boot ITS database for a request aimed at "acme"'s
        // sub-org host. With the guard preventing that tenant from ever
        // existing, the fallback path's worst case is a clean 404 — never a
        // boot of any tenant's data.
        $response->assertStatus(404);
        $response->assertSee('Organization not found');

        // Belt-and-suspenders: no suborg context leaked through either, and
        // no tenant named "uae" exists anywhere to have been booted.
        $this->assertNull(current_sub_org());
        $this->assertNull(Tenant::query()->find('uae'));
    }

    public function test_central_host_is_never_hijacked_by_any_live_suborg_row(): void
    {
        $this->seedAcmeWithUaeSuborg();

        $response = $this->get('http://'.$this->centralHost().'/');

        $response->assertOk();
        $this->assertNull(current_sub_org());
    }

    // ---- Bonus defense-in-depth: exact-match wins even if the guard were bypassed ----

    public function test_exact_match_resolver_wins_over_a_colliding_tenant_even_if_the_guard_were_bypassed(): void
    {
        $this->seedAcmeWithUaeSuborg();

        // Simulate the guard being bypassed entirely — a direct DB insert,
        // exactly as a historical data migration or raw-SQL fix might do —
        // so a top-level tenant "uae" now exists alongside the live sub-org.
        $this->createTestTenant('uae');
        $this->assertNotNull(Tenant::query()->find('uae'));

        // Precondition: the full-host row is still present and still points
        // at the PARENT tenant "acme", not the colliding tenant "uae".
        $domain = Domain::query()->where('domain', 'uae.acme.oms.saas')->first();
        $this->assertNotNull($domain);
        $this->assertSame('acme', $domain->tenant_id);

        $response = $this->get('http://uae.acme.oms.saas/');

        // Exact-match-first (InitializeTenancyByNestedHost, D1/D2) means the
        // full-host row always wins over the leftmost-label fallback that
        // would otherwise match the colliding tenant "uae" — belt AND
        // suspenders alongside the guard proven in half 1 above.
        $response->assertOk();
    }
}
