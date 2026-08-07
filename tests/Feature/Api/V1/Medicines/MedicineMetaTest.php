<?php

namespace Tests\Feature\Api\V1\Medicines;

use App\Http\Middleware\CheckModuleEnabled;
use App\Models\AppSetting;
use App\Models\Company;
use App\Models\Medicine;
use App\Models\Systemic;
use App\Models\Therapeutic;
use App\Models\Unit;
use App\Models\User;
use App\Support\Settings\Settings;
use Database\Seeders\PriceTierSeeder;
use Laravel\Sanctum\Sanctum;
use Stancl\Tenancy\Middleware\InitializeTenancyByDomainOrSubdomain;
use Stancl\Tenancy\Middleware\PreventAccessFromCentralDomains;
use Tests\Concerns\InitializesNcdaTenant;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * `medicines` is a tenant-locked module (`only_tenants => ['ncda']`), so these
 * `module:medicines`-gated routes 403 in central context — every test here runs
 * inside an initialized `ncda` tenant (see InitializesNcdaTenant).
 */
class MedicineMetaTest extends TestCase
{
    use InitializesNcdaTenant, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutMiddleware([
            PreventAccessFromCentralDomains::class,
            InitializeTenancyByDomainOrSubdomain::class,
        ]);

        $this->initializeNcdaTenant();

        AppSetting::query()->updateOrCreate(
            ['key' => 'modules.medicines'],
            ['value_bool' => true]
        );

        // Tenancy init caches an app_settings snapshot under the tenant-scoped
        // key BEFORE the row above exists (Settings::cacheKey()), so the mirror
        // must be re-read or `module:medicines` sees an uninstalled module.
        Settings::flushCache();

        Sanctum::actingAs(User::factory()->create());
    }

    /**
     * `forms` + `pack_sizes` were REMOVED from this payload on 2026-07-14 — they
     * folded into `units`, and the pack quantity into `medicine_prices.qty`.
     * `price_tiers` (the fixed five) is new.
     */
    public function test_meta_returns_lookups(): void
    {
        (new PriceTierSeeder)->run();

        Unit::factory()->count(3)->create();
        $sys = Systemic::factory()->create(['name' => 'Cardio']);
        Therapeutic::factory()->create(['name' => 'BB', 'systemic_id' => $sys->id]);
        Company::factory()->count(4)->create();

        $resp = $this->getJson('/api/v1/medicines/meta')->assertOk();

        $resp->assertJsonCount(3, 'data.units');
        $resp->assertJsonCount(5, 'data.price_tiers');
        $resp->assertJsonPath('data.therapeutics.0.systemic_name', 'Cardio');
        $this->assertGreaterThan(0, count($resp->json('data.top_companies')));

        // The retired keys must be gone, not merely empty — a mobile client that
        // still reads `forms` should fail loudly rather than render an empty list.
        $this->assertArrayNotHasKey('forms', $resp->json('data'));
        $this->assertArrayNotHasKey('pack_sizes', $resp->json('data'));
    }

    public function test_top_companies_count_excludes_draft_medicines(): void
    {
        // Creating Medicine rows flushes the Settings cache, and the module-state
        // re-read lands on a different connection than setUp's write (tenancy
        // middleware is bypassed here), which spuriously 403s the gated route.
        // The module gate is covered by other tests — this one targets the
        // top_companies count, so bypass the gate to exercise the controller.
        $this->withoutMiddleware(CheckModuleEnabled::class);

        $company = Company::factory()->create(['name' => 'Acme Pharma']);

        // One published medicine + two drafts for the same company.
        Medicine::factory()->create(['company_id' => $company->id]);
        Medicine::factory()->draft()->create(['company_id' => $company->id]);
        Medicine::factory()->draft()->create(['company_id' => $company->id]);

        $resp = $this->getJson('/api/v1/medicines/meta')->assertOk();

        $top = collect($resp->json('data.top_companies'))
            ->firstWhere('id', $company->id);

        $this->assertNotNull($top, 'company should appear in top_companies');
        $this->assertSame(1, $top['medicines_count'], 'drafts must not inflate the count');
    }

    /**
     * DELETED: `test_unauthenticated_request_is_rejected`.
     *
     * It asserted the OPPOSITE of what Wave 3 rules, and had been `markTestSkipped`
     * since Task 17 — so it never noticed either way. Spec §10 heads this endpoint
     * "Public (no auth)", and Wave 3 makes it so: `meta` carries only lookups (unit
     * names, tier labels, the therapeutic tree) and not one generic, brand, company
     * or supplier row, so none of the six §7.3 flags has an opinion about it.
     *
     * The replacement lives in PublicVisibilityApiTest, whose setUp does NOT
     * authenticate — this class's does, so an "anonymous" assertion here could not
     * prove anonymity and would be a false green.
     */

    /**
     * WAVE 3 SHAPE FIXES — three keys the client reads and the server never sent.
     *
     * Found by reading the client (`CatalogMeta.fromJson`), not the spec. The one
     * that actually breaks a feature is `tiers`: the server shipped `price_tiers`,
     * the client reads `tiers`, so `CatalogMeta.mrpTier` was permanently null and
     * the add-brand form could not enforce "MRP is compulsory" (§5.3) against a real
     * tier id.
     */
    public function test_meta_emits_the_keys_the_v2_client_reads(): void
    {
        (new PriceTierSeeder)->run();

        $resp = $this->getJson('/api/v1/medicines/meta')->assertOk();

        // `tiers` and `price_tiers` are the SAME list under two keys. `tiers` is
        // canonical; `price_tiers` stays until the v1 build is retired, and dropping
        // it would break the app in production.
        $this->assertSame($resp->json('data.price_tiers'), $resp->json('data.tiers'));
        $resp->assertJsonCount(5, 'data.tiers');

        // The client keys "MRP is compulsory" off `tier.key`, never the label or id.
        $this->assertContains('mrp', collect($resp->json('data.tiers'))->pluck('key')->all());

        // §7.5 — tier KEYS, never ids. `mrp` can never be absent.
        $this->assertContains('mrp', $resp->json('data.default_price_tiers'));

        $this->assertIsArray($resp->json('data.pregnancy_categories'));
    }

    /**
     * Appendix B decision #6: the systems tree EMBEDS `therapeutics[]` at each node,
     * so one call serves the whole browse tree.
     *
     * Built with a real PARENT → CHILD nesting on purpose. A flat fixture would let a
     * broken recursion pass: `children` would be `[]` either way, and the test would
     * prove nothing about the one thing this method exists to do.
     */
    public function test_meta_systems_tree_nests_children_and_embeds_therapeutics(): void
    {
        $root = Systemic::factory()->create(['name' => 'Cardiovascular System', 'parent_id' => null]);
        $child = Systemic::factory()->create(['name' => 'Antihypertensives', 'parent_id' => $root->id]);

        Therapeutic::factory()->create(['name' => 'Loop diuretics', 'systemic_id' => $child->id]);

        $resp = $this->getJson('/api/v1/medicines/meta')->assertOk();

        $systems = collect($resp->json('data.systems'));

        // Only ROOTS at the top level — a child must not also appear there, or the
        // client renders it twice.
        $this->assertSame(['Cardiovascular System'], $systems->pluck('name')->all());

        $resp->assertJsonPath('data.systems.0.children.0.name', 'Antihypertensives');
        $resp->assertJsonPath('data.systems.0.children.0.therapeutics.0.name', 'Loop diuretics');
    }
}
