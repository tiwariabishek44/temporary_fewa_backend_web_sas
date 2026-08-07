<?php

namespace Tests\Feature\Api\V1\Medicines;

use App\Models\AppSetting;
use App\Models\Company;
use App\Models\Generic;
use App\Models\Medicine;
use App\Models\MedicinePrice;
use App\Models\Systemic;
use App\Models\Therapeutic;
use App\Models\Unit;
use App\Models\User;
use App\Support\Settings\Settings;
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
class MedicinesApiTest extends TestCase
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

    private function medicine(array $overrides = [], string $unitSlug = 'tablet'): Medicine
    {
        $medicine = Medicine::factory()->create(array_merge([
            'company_id'   => Company::factory()->create()->id,
            'generic_id'   => Generic::factory()->create()->id,
        ], $overrides));

        // Every brand carries at least an MRP — `form_id` / `pack_size_id`
        // retired into medicine_prices (unit + qty) on 2026-07-14.
        // `units.slug` is UNIQUE, so the unit is shared across brands (which is
        // also the truth: "Tablet" is one unit, not one per product).
        MedicinePrice::factory()->tier('mrp')->create([
            'medicine_id' => $medicine->id,
            'unit_id'     => $this->unitId($unitSlug),
            'qty'         => 1,
            'price_npr'   => '7.00',
        ]);

        return $medicine;
    }

    private function unitId(string $slug = 'tablet'): int
    {
        return (int) Unit::query()->firstOrCreate(
            ['slug' => $slug],
            ['name' => ucfirst($slug), 'sort_order' => 0, 'is_active' => true],
        )->id;
    }

    public function test_index_returns_envelope_with_items_and_cursors(): void
    {
        $this->medicine(['name' => 'A']);
        $this->medicine(['name' => 'B']);

        $r = $this->getJson('/api/v1/medicines')->assertOk();

        $r->assertJsonStructure(['data' => ['items'], 'meta' => ['cursors'], 'error']);
        $this->assertCount(2, $r->json('data.items'));
    }

    public function test_inactive_medicines_excluded_from_index(): void
    {
        $this->medicine(['name' => 'Visible', 'is_active' => true]);
        $this->medicine(['name' => 'Hidden', 'is_active' => false]);

        $names = collect($this->getJson('/api/v1/medicines')->json('data.items'))->pluck('name')->all();
        $this->assertContains('Visible', $names);
        $this->assertNotContains('Hidden', $names);
    }

    public function test_filter_by_company(): void
    {
        $c1 = Company::factory()->create();
        $c2 = Company::factory()->create();
        $this->medicine(['name' => 'M1', 'company_id' => $c1->id]);
        $this->medicine(['name' => 'M2', 'company_id' => $c2->id]);

        $r = $this->getJson('/api/v1/medicines?company_id=' . $c1->id)->assertOk();
        $names = collect($r->json('data.items'))->pluck('name')->all();

        $this->assertSame(['M1'], $names);
    }

    public function test_search_endpoint_ranks_prefix_first(): void
    {
        $this->medicine(['name' => 'Crocin']);
        $this->medicine(['name' => 'Macrocin']);

        $r = $this->getJson('/api/v1/medicines/search?q=crocin')->assertOk();
        $first = $r->json('data.items.0.name');

        $this->assertSame('Crocin', $first);
    }

    public function test_search_under_min_length_returns_empty(): void
    {
        $this->medicine(['name' => 'Crocin']);

        $r = $this->getJson('/api/v1/medicines/search?q=c')->assertOk();
        $this->assertSame([], $r->json('data.items'));
    }

    public function test_show_returns_detail_with_relations(): void
    {
        $med = $this->medicine(['name' => 'X', 'slug' => 'x-detail']);

        $r = $this->getJson('/api/v1/medicines/x-detail')->assertOk();

        $r->assertJsonPath('data.name', 'X');
        $r->assertJsonStructure(['data' => [
            'company', 'generic',
            'prices' => [['tier' => ['key', 'label'], 'unit' => ['name'], 'qty', 'price_npr', 'price_per_base_unit']],
        ]]);

        // `form` + `pack_size` retired — a brand's unit and pack quantity are
        // per-tier facts and now live on each price row.
        $this->assertArrayNotHasKey('form', $r->json('data'));
        $this->assertArrayNotHasKey('pack_size', $r->json('data'));
    }

    public function test_show_404_on_unknown_slug(): void
    {
        $this->getJson('/api/v1/medicines/does-not-exist')->assertStatus(404);
    }

    public function test_envelope_shape_on_search(): void
    {
        $this->medicine(['name' => 'Sample One']);

        $r = $this->getJson('/api/v1/medicines/search?q=Sample')->assertOk();
        $r->assertJsonStructure(['data' => ['items'], 'meta', 'error']);
    }

    // ---------------------------------------------------------------------
    // Slug filters (canonical): ?company= ?generic= ?unit= ?therapeutic=
    //
    // The brand list is the endpoint the mobile client hits hardest, and the ids
    // it currently round-trips are database PKs — an enumeration surface, and
    // meaningless across environments. Slugs are the contract from here on.
    //
    // `?form=` retired with the `medicine_forms` table (Commercial × Reference
    // merge): forms folded into `units`, so the dimension is now `?unit=`.
    // ---------------------------------------------------------------------

    public function test_filter_by_company_slug(): void
    {
        $c1 = Company::factory()->create(['slug' => 'nepal-pharma']);
        $c2 = Company::factory()->create(['slug' => 'other-pharma']);

        $this->medicine(['name' => 'M1', 'company_id' => $c1->id]);
        $this->medicine(['name' => 'M2', 'company_id' => $c2->id]);

        $r = $this->getJson('/api/v1/medicines?company=nepal-pharma')->assertOk();

        $this->assertSame(['M1'], collect($r->json('data.items'))->pluck('name')->all());
    }

    public function test_filter_by_generic_slug(): void
    {
        $g1 = Generic::factory()->create(['slug' => 'paracetamol']);
        $g2 = Generic::factory()->create(['slug' => 'ibuprofen']);

        $this->medicine(['name' => 'Crocin', 'generic_id' => $g1->id]);
        $this->medicine(['name' => 'Brufen', 'generic_id' => $g2->id]);

        $r = $this->getJson('/api/v1/medicines?generic=paracetamol')->assertOk();

        $this->assertSame(['Crocin'], collect($r->json('data.items'))->pluck('name')->all());
    }

    public function test_filter_by_unit_slug(): void
    {
        // `form` retired into `unit`; a brand's unit lives on its price rows.
        $this->medicine(['name' => 'Solid'], 'tablet');
        $this->medicine(['name' => 'Liquid'], 'syrup');

        $r = $this->getJson('/api/v1/medicines?unit=tablet')->assertOk();

        $this->assertSame(['Solid'], collect($r->json('data.items'))->pluck('name')->all());
    }

    /**
     * TRAP: the therapeutic filter reaches the brand through
     * `generic.therapeutics` — a pivot. A fixture whose generics carry NO classes
     * makes `whereHas` a no-op that still "returns the right rows", so the test
     * would pass against a filter that does nothing. Both generics below are given
     * a real class through the pivot.
     */
    public function test_filter_by_therapeutic_slug(): void
    {
        $sys = Systemic::factory()->create();
        $wanted = Therapeutic::factory()->create(['systemic_id' => $sys->id, 'slug' => 'loop-diuretics']);
        $other = Therapeutic::factory()->create(['systemic_id' => $sys->id, 'slug' => 'antihistamines']);

        $inGeneric = Generic::factory()->withTherapeutics($wanted)->create();
        $outGeneric = Generic::factory()->withTherapeutics($other)->create();

        $this->medicine(['name' => 'Lasix', 'generic_id' => $inGeneric->id]);
        $this->medicine(['name' => 'Cetzine', 'generic_id' => $outGeneric->id]);

        $r = $this->getJson('/api/v1/medicines?therapeutic=loop-diuretics')->assertOk();

        $this->assertSame(['Lasix'], collect($r->json('data.items'))->pluck('name')->all());
    }

    public function test_an_unknown_slug_returns_no_rows_rather_than_every_row(): void
    {
        $this->medicine(['name' => 'M1']);
        $this->medicine(['name' => 'M2']);

        foreach (['company', 'generic', 'unit', 'therapeutic'] as $param) {
            $r = $this->getJson('/api/v1/medicines?' . $param . '=no-such-thing')->assertOk();

            $this->assertSame(
                [],
                $r->json('data.items'),
                "?{$param}= with an unknown slug must match nothing, not everything.",
            );
        }
    }

    /**
     * PIN — DO NOT DELETE.
     *
     * The NCDA build in production sends `?company_id=` / `?generic_id=` /
     * `?unit_id=` / `?therapeutic_id=`. They are deprecated, not gone: dropping
     * them before the slug-sending app has rolled out breaks the medicines tab
     * for every user still on the old build. (`?form_id=` retired with the
     * `medicine_forms` table — the dimension is now `unit`.)
     */
    public function test_the_deprecated_id_aliases_still_filter_for_the_app_already_in_production(): void
    {
        $sys = Systemic::factory()->create();
        $th = Therapeutic::factory()->create(['systemic_id' => $sys->id]);
        $otherTh = Therapeutic::factory()->create(['systemic_id' => $sys->id]);

        $generic = Generic::factory()->withTherapeutics($th)->create();
        $otherGeneric = Generic::factory()->withTherapeutics($otherTh)->create();

        $company = Company::factory()->create();
        $otherCompany = Company::factory()->create();
        $unitId = $this->unitId('tablet');

        $this->medicine([
            'name'       => 'In',
            'company_id' => $company->id,
            'generic_id' => $generic->id,
        ], 'tablet');
        $this->medicine([
            'name'       => 'Out',
            'company_id' => $otherCompany->id,
            'generic_id' => $otherGeneric->id,
        ], 'syrup');

        $queries = [
            'company_id'     => $company->id,
            'generic_id'     => $generic->id,
            'unit_id'        => $unitId,
            'therapeutic_id' => $th->id,
        ];

        foreach ($queries as $param => $id) {
            $r = $this->getJson('/api/v1/medicines?' . $param . '=' . $id)->assertOk();

            $this->assertSame(
                ['In'],
                collect($r->json('data.items'))->pluck('name')->all(),
                "The deprecated ?{$param}= alias must keep working until the new app has rolled out.",
            );
        }
    }

    /** When both are sent, the canonical slug wins and the legacy id is ignored. */
    public function test_the_slug_wins_when_both_the_slug_and_the_deprecated_id_are_sent(): void
    {
        $wanted = Company::factory()->create(['slug' => 'wanted-pharma']);
        $ignored = Company::factory()->create(['slug' => 'ignored-pharma']);

        $this->medicine(['name' => 'Wanted', 'company_id' => $wanted->id]);
        $this->medicine(['name' => 'Ignored', 'company_id' => $ignored->id]);

        $r = $this->getJson('/api/v1/medicines?company=wanted-pharma&company_id=' . $ignored->id)->assertOk();

        $this->assertSame(['Wanted'], collect($r->json('data.items'))->pluck('name')->all());
    }
}
