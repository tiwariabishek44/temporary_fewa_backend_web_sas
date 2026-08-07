<?php

namespace Tests\Feature\Api\V1\Medicines;

use App\Models\AppSetting;
use App\Models\Company;
use App\Models\Generic;
use App\Models\Indication;
use App\Models\Medicine;
use App\Models\MedicinePrice;
use App\Models\PregnancyCategory;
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
class GenericsApiTest extends TestCase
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

    public function test_index_returns_envelope(): void
    {
        Generic::factory()->count(3)->create();

        $r = $this->getJson('/api/v1/medicines/generics')->assertOk();
        $r->assertJsonStructure(['data' => ['items'], 'meta' => ['cursors']]);
    }

    /**
     * The detail endpoint, exercised against a generic that ACTUALLY HAS classes,
     * a systemic, and a pregnancy category.
     *
     * This test exists because of a specific hole: an eager-load only executes when
     * the relation has rows. Every other detail test here builds a bare
     * `Generic::factory()`, so `primaryTherapeutic.systemic` and `therapeutics.systemic`
     * never resolve a single row and the suite would stay green over a broken join.
     * (`primaryTherapeutic` is a HasOneThrough — it JOINs `generic_therapeutic`, which
     * is exactly the kind of query that breaks quietly.) Track C hit the same class of
     * bug on a nested `form:id,name` and shipped a live 500 behind green tests.
     */
    public function test_detail_exposes_every_therapeutic_class_the_pregnancy_category_and_the_dims_clinical_fields(): void
    {
        $sys = Systemic::factory()->create(['name' => 'Cardiovascular System']);
        $primary = Therapeutic::factory()->create(['systemic_id' => $sys->id, 'name' => 'Loop diuretics']);
        $secondary = Therapeutic::factory()->create(['systemic_id' => $sys->id, 'name' => 'Antihypertensives']);

        $category = PregnancyCategory::query()->create(['code' => 'C', 'note' => 'Risk cannot be ruled out.']);

        $gen = Generic::factory()->create([
            'name'                   => 'Furosemide',
            'slug'                   => 'furosemide',
            'general_dose'           => '20-80 mg daily',
            'interactions'           => 'Aminoglycosides.',
            'indication_text'        => 'Oedema, Hypertension.',
            'contra_indication_text' => 'Anuria.',
            'pregnancy_category_id'  => $category->id,
        ]);

        $gen->therapeutics()->attach([
            $primary->id   => ['is_primary' => true],
            $secondary->id => ['is_primary' => false],
        ]);

        $r = $this->getJson('/api/v1/medicines/generics/furosemide')->assertOk();

        // The legacy single-class key keeps its exact shape (the mobile app reads it),
        // now sourced from the primary pivot row rather than the dropped column.
        $r->assertJsonPath('data.therapeutic.name', 'Loop diuretics');
        $r->assertJsonPath('data.therapeutic.systemic.name', 'Cardiovascular System');

        // ...and the full class list, which the single key cannot express.
        $classes = collect($r->json('data.therapeutics'));
        $this->assertCount(2, $classes);
        $this->assertEqualsCanonicalizing(
            ['Loop diuretics', 'Antihypertensives'],
            $classes->pluck('name')->all(),
        );
        $this->assertSame(
            ['Loop diuretics'],
            $classes->where('is_primary', true)->pluck('name')->values()->all(),
            'Exactly one class may be flagged primary.',
        );
        $this->assertSame('Cardiovascular System', $classes->firstWhere('name', 'Loop diuretics')['systemic']['name']);

        $r->assertJsonPath('data.pregnancy_category.code', 'C');
        $r->assertJsonPath('data.general_dose', '20-80 mg daily');
        $r->assertJsonPath('data.interactions', 'Aminoglycosides.');
        $r->assertJsonPath('data.indication_text', 'Oedema, Hypertension.');
        $r->assertJsonPath('data.contra_indication_text', 'Anuria.');
    }

    public function test_detail_is_fine_when_the_generic_has_no_class_and_no_pregnancy_category(): void
    {
        Generic::factory()->create(['name' => 'Orphanol', 'slug' => 'orphanol']);

        $r = $this->getJson('/api/v1/medicines/generics/orphanol')->assertOk();

        $r->assertJsonPath('data.therapeutic', null);
        $r->assertJsonPath('data.therapeutics', []);
        $r->assertJsonPath('data.pregnancy_category', null);
    }

    /**
     * Brand detail eager-loads `generic.primaryTherapeutic.systemic`. That nested
     * HasOneThrough only runs when the brand's generic actually carries a class —
     * and `MedicinesApiTest`'s helper builds a class-less generic, so nothing there
     * covers it. Built without `form_id`/`pack_size_id` (both retired). `status` +
     * `is_active` are explicit: the Commercial merge made `medicines.status` default
     * to `draft`, so a raw create is hidden from the published() read path otherwise.
     */
    public function test_brand_detail_resolves_its_generics_primary_class(): void
    {
        $sys = Systemic::factory()->create(['name' => 'Cardio']);
        $th = Therapeutic::factory()->create(['systemic_id' => $sys->id, 'name' => 'Loop diuretics']);

        $gen = Generic::factory()->create(['name' => 'Furosemide']);
        $gen->therapeutics()->attach($th->id, ['is_primary' => true]);

        Medicine::query()->create([
            'name'       => 'Lasix 40mg',
            'slug'       => 'lasix-40mg',
            'strength'   => '40mg',
            'company_id' => Company::factory()->create()->id,
            'generic_id' => $gen->id,
            'status'     => Medicine::STATUS_PUBLISHED,
            'is_active'  => true,
        ]);

        $this->getJson('/api/v1/medicines/lasix-40mg')
            ->assertOk()
            ->assertJsonPath('data.name', 'Lasix 40mg');
    }

    public function test_filter_by_therapeutic(): void
    {
        $sys = Systemic::factory()->create();
        $th = Therapeutic::factory()->create(['systemic_id' => $sys->id]);

        Generic::factory()->withTherapeutics($th)->create(['name' => 'In']);
        Generic::factory()->create(['name' => 'Out']);

        $r = $this->getJson('/api/v1/medicines/generics?therapeutic_id=' . $th->id)->assertOk();
        $names = collect($r->json('data.items'))->pluck('name')->all();

        $this->assertSame(['In'], $names);
    }

    /**
     * The filter must match on ANY of a generic's classes, not just its primary
     * one — 291 of the 1,853 DIMS generics carry more than one.
     */
    public function test_filter_by_therapeutic_matches_a_non_primary_class(): void
    {
        $sys = Systemic::factory()->create();
        $primary = Therapeutic::factory()->create(['systemic_id' => $sys->id]);
        $secondary = Therapeutic::factory()->create(['systemic_id' => $sys->id]);

        Generic::factory()->withTherapeutics($primary, $secondary)->create(['name' => 'Multi']);
        Generic::factory()->create(['name' => 'Out']);

        $r = $this->getJson('/api/v1/medicines/generics?therapeutic_id=' . $secondary->id)->assertOk();

        $this->assertSame(['Multi'], collect($r->json('data.items'))->pluck('name')->all());
    }

    public function test_filter_by_systemic(): void
    {
        $sys1 = Systemic::factory()->create();
        $sys2 = Systemic::factory()->create();
        $th1 = Therapeutic::factory()->create(['systemic_id' => $sys1->id]);
        $th2 = Therapeutic::factory()->create(['systemic_id' => $sys2->id]);

        Generic::factory()->withTherapeutics($th1)->create(['name' => 'A']);
        Generic::factory()->withTherapeutics($th2)->create(['name' => 'B']);

        $r = $this->getJson('/api/v1/medicines/generics?systemic_id=' . $sys1->id)->assertOk();
        $names = collect($r->json('data.items'))->pluck('name')->all();

        $this->assertSame(['A'], $names);
    }

    /**
     * The `therapeutic_name` key is what the mobile app reads; it must survive
     * the move from the scalar column to the pivot.
     */
    public function test_list_still_exposes_therapeutic_name_from_the_primary_class(): void
    {
        $sys = Systemic::factory()->create();
        $th = Therapeutic::factory()->create(['systemic_id' => $sys->id, 'name' => 'Loop diuretics']);

        Generic::factory()->withTherapeutics($th)->create(['name' => 'Furosemide']);

        $r = $this->getJson('/api/v1/medicines/generics?q=Furosemide')->assertOk();

        $this->assertSame('Loop diuretics', $r->json('data.items.0.therapeutic_name'));
    }

    public function test_detail_groups_indications_by_type(): void
    {
        $gen = Generic::factory()->create(['slug' => 'paracetamol']);
        $i1 = Indication::factory()->create(['name' => 'Fever']);
        $i2 = Indication::factory()->create(['name' => 'Liver disease']);

        $gen->indications()->attach([
            $i1->id => ['type' => 'indication'],
            $i2->id => ['type' => 'contra_indication'],
        ]);

        $r = $this->getJson('/api/v1/medicines/generics/paracetamol')->assertOk();

        $r->assertJsonPath('data.indications.0.name', 'Fever');
        $r->assertJsonPath('data.contra_indications.0.name', 'Liver disease');
    }

    public function test_404_on_unknown_slug(): void
    {
        $this->getJson('/api/v1/medicines/generics/missing')->assertStatus(404);
    }

    /**
     * REGRESSION (2026-07-14). `GET medicines/generics/{slug}` eager-loads the
     * generic's brands. It used to nest `'form:id,name'`, and `form` retired
     * with `medicines.form_id` — so this endpoint 500s the moment a generic
     * actually HAS a brand.
     *
     * Every test above it was green while that bug was live, because none of
     * them attached a medicine to the generic: with zero brands loaded, Eloquent
     * never runs the nested eager-load and the dead relation is never touched.
     * A green suite proved nothing. This test attaches a brand on purpose.
     */
    public function test_show_loads_brands_with_their_tier_prices(): void
    {
        $generic = Generic::factory()->create(['slug' => 'montelukast']);

        $medicine = Medicine::factory()->create([
            'name' => 'Lukast 4mg',
            'generic_id' => $generic->id,
            'company_id' => Company::factory()->create(['name' => 'Magnus Pharma'])->id,
        ]);

        MedicinePrice::factory()->tier('mrp')->create([
            'medicine_id' => $medicine->id,
            'unit_id' => Unit::factory()->named('Tablet')->create()->id,
            'qty' => 1,
            'price_npr' => '7.00',
        ]);

        $r = $this->getJson('/api/v1/medicines/generics/montelukast')->assertOk();

        $this->assertContains('Lukast 4mg', collect($r->json('data.medicines'))->pluck('name')->all());
    }

    /** A pending member submission must not surface under its generic. */
    public function test_show_excludes_unpublished_brands(): void
    {
        $generic = Generic::factory()->create(['slug' => 'paracetamol']);

        Medicine::factory()->create(['name' => 'Live Brand', 'generic_id' => $generic->id]);
        Medicine::factory()->pending()->create([
            'name' => 'Pending Brand',
            'generic_id' => $generic->id,
            'is_active' => true,
        ]);

        $r = $this->getJson('/api/v1/medicines/generics/paracetamol')->assertOk();
        $names = collect($r->json('data.medicines'))->pluck('name')->all();

        $this->assertContains('Live Brand', $names);
        $this->assertNotContains('Pending Brand', $names);
    }

    // ---------------------------------------------------------------------
    // Slug filters (canonical) — see the `?therapeutic=` / `?systemic=` block
    // in GenericController. Sequential integer PKs must not be the contract:
    // they are an enumeration leak and they are not stable across environments.
    //
    // TRAP: every fixture below MUST actually attach a therapeutic through the
    // pivot. A `whereHas('therapeutics', ...)` over class-less generics filters
    // nothing while still returning "the right" rows, so a test written without
    // `withTherapeutics()` passes identically whether the filter works or not.
    // ---------------------------------------------------------------------

    public function test_filter_by_therapeutic_slug(): void
    {
        $sys = Systemic::factory()->create();
        $th = Therapeutic::factory()->create(['systemic_id' => $sys->id, 'slug' => 'loop-diuretics']);
        $other = Therapeutic::factory()->create(['systemic_id' => $sys->id, 'slug' => 'antihistamines']);

        Generic::factory()->withTherapeutics($th)->create(['name' => 'In']);
        Generic::factory()->withTherapeutics($other)->create(['name' => 'Out']);

        $r = $this->getJson('/api/v1/medicines/generics?therapeutic=loop-diuretics')->assertOk();

        $this->assertSame(['In'], collect($r->json('data.items'))->pluck('name')->all());
    }

    /** A slug filter must match ANY class, exactly as the id filter does. */
    public function test_filter_by_therapeutic_slug_matches_a_non_primary_class(): void
    {
        $sys = Systemic::factory()->create();
        $primary = Therapeutic::factory()->create(['systemic_id' => $sys->id, 'slug' => 'primary-class']);
        $secondary = Therapeutic::factory()->create(['systemic_id' => $sys->id, 'slug' => 'secondary-class']);

        Generic::factory()->withTherapeutics($primary, $secondary)->create(['name' => 'Multi']);
        Generic::factory()->withTherapeutics($primary)->create(['name' => 'Single']);

        $r = $this->getJson('/api/v1/medicines/generics?therapeutic=secondary-class')->assertOk();

        $this->assertSame(['Multi'], collect($r->json('data.items'))->pluck('name')->all());
    }

    public function test_filter_by_systemic_slug(): void
    {
        $sys1 = Systemic::factory()->create(['slug' => 'cardiovascular-system']);
        $sys2 = Systemic::factory()->create(['slug' => 'respiratory-system']);
        $th1 = Therapeutic::factory()->create(['systemic_id' => $sys1->id]);
        $th2 = Therapeutic::factory()->create(['systemic_id' => $sys2->id]);

        Generic::factory()->withTherapeutics($th1)->create(['name' => 'A']);
        Generic::factory()->withTherapeutics($th2)->create(['name' => 'B']);

        $r = $this->getJson('/api/v1/medicines/generics?systemic=cardiovascular-system')->assertOk();

        $this->assertSame(['A'], collect($r->json('data.items'))->pluck('name')->all());
    }

    public function test_slug_and_systemic_slug_combine(): void
    {
        $sys1 = Systemic::factory()->create(['slug' => 'sys-one']);
        $sys2 = Systemic::factory()->create(['slug' => 'sys-two']);
        $th1 = Therapeutic::factory()->create(['systemic_id' => $sys1->id, 'slug' => 'ther-one']);
        $th2 = Therapeutic::factory()->create(['systemic_id' => $sys2->id, 'slug' => 'ther-two']);

        Generic::factory()->withTherapeutics($th1)->create(['name' => 'Both']);
        Generic::factory()->withTherapeutics($th2)->create(['name' => 'Neither']);

        $r = $this->getJson('/api/v1/medicines/generics?therapeutic=ther-one&systemic=sys-one')->assertOk();

        $this->assertSame(['Both'], collect($r->json('data.items'))->pluck('name')->all());
    }

    /**
     * A garbage slug must return NOTHING. Silently degrading to "every row" is the
     * worst outcome available: the caller believes it is looking at a filtered list.
     */
    public function test_an_unknown_therapeutic_slug_returns_no_rows_rather_than_every_row(): void
    {
        $sys = Systemic::factory()->create();
        $th = Therapeutic::factory()->create(['systemic_id' => $sys->id, 'slug' => 'real-class']);

        Generic::factory()->withTherapeutics($th)->create(['name' => 'A']);
        Generic::factory()->withTherapeutics($th)->create(['name' => 'B']);

        $r = $this->getJson('/api/v1/medicines/generics?therapeutic=no-such-class')->assertOk();

        $this->assertSame([], $r->json('data.items'));
    }

    public function test_an_unknown_systemic_slug_returns_no_rows_rather_than_every_row(): void
    {
        $sys = Systemic::factory()->create(['slug' => 'real-system']);
        $th = Therapeutic::factory()->create(['systemic_id' => $sys->id]);

        Generic::factory()->withTherapeutics($th)->create(['name' => 'A']);
        Generic::factory()->withTherapeutics($th)->create(['name' => 'B']);

        $r = $this->getJson('/api/v1/medicines/generics?systemic=no-such-system')->assertOk();

        $this->assertSame([], $r->json('data.items'));
    }

    /**
     * PIN — DO NOT DELETE.
     *
     * `?therapeutic_id=` / `?systemic_id=` are deprecated, but the NCDA build in
     * production TODAY sends them (it hardcoded ids precisely because the backend
     * used to ignore slugs). Removing them before that app has rolled out ships a
     * broken medicines tab to every user who has not updated. They may only go once
     * the slug-sending release is out in the field.
     */
    public function test_the_deprecated_id_aliases_still_filter_for_the_app_already_in_production(): void
    {
        $sys = Systemic::factory()->create();
        $otherSys = Systemic::factory()->create();
        $th = Therapeutic::factory()->create(['systemic_id' => $sys->id]);
        $otherTh = Therapeutic::factory()->create(['systemic_id' => $otherSys->id]);

        Generic::factory()->withTherapeutics($th)->create(['name' => 'In']);
        Generic::factory()->withTherapeutics($otherTh)->create(['name' => 'Out']);

        $byTherapeutic = $this->getJson('/api/v1/medicines/generics?therapeutic_id=' . $th->id)->assertOk();
        $this->assertSame(['In'], collect($byTherapeutic->json('data.items'))->pluck('name')->all());

        $bySystemic = $this->getJson('/api/v1/medicines/generics?systemic_id=' . $sys->id)->assertOk();
        $this->assertSame(['In'], collect($bySystemic->json('data.items'))->pluck('name')->all());
    }

    /** When a caller sends both, the canonical slug wins and the legacy id is ignored. */
    public function test_the_slug_wins_when_both_the_slug_and_the_deprecated_id_are_sent(): void
    {
        $sys = Systemic::factory()->create(['slug' => 'wanted-system']);
        $otherSys = Systemic::factory()->create();
        $wanted = Therapeutic::factory()->create(['systemic_id' => $sys->id, 'slug' => 'wanted-class']);
        $ignored = Therapeutic::factory()->create(['systemic_id' => $otherSys->id, 'slug' => 'ignored-class']);

        Generic::factory()->withTherapeutics($wanted)->create(['name' => 'Wanted']);
        Generic::factory()->withTherapeutics($ignored)->create(['name' => 'Ignored']);

        $r = $this->getJson(
            '/api/v1/medicines/generics?therapeutic=wanted-class&therapeutic_id=' . $ignored->id
            . '&systemic=wanted-system&systemic_id=' . $otherSys->id
        )->assertOk();

        $this->assertSame(['Wanted'], collect($r->json('data.items'))->pluck('name')->all());
    }
}
