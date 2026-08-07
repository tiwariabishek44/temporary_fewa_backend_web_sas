<?php

namespace Tests\Feature\Api\V1\Medicines;

use App\Models\AppSetting;
use App\Models\Company;
use App\Models\Definition;
use App\Models\Generic;
use App\Models\Medicine;
use App\Models\User;
use App\Services\Medicines\MedicineCatalogSettings;
use App\Support\Settings\Settings;
use Laravel\Sanctum\Sanctum;
use Stancl\Tenancy\Middleware\InitializeTenancyByDomainOrSubdomain;
use Stancl\Tenancy\Middleware\PreventAccessFromCentralDomains;
use Tests\Concerns\InitializesNcdaTenant;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * Wave 3 — the six §7.3 public-visibility flags, proven AT THE DATA LAYER.
 *
 * ## What "proven" means here, and why it is not obvious
 * A flag that merely hides a section in a view is not a gate — the rows have
 * already been fetched and (on the API) already serialised. So every test below
 * asserts on the RESPONSE BODY or the STATUS of an ANONYMOUS request: either the
 * request is refused outright, or the payload provably does not contain the
 * withheld rows. None of them asserts "the view didn't render it".
 *
 * ## The other half of each flag: authenticated viewers pass
 * §7.3's switches are worded for "anonymous (not-logged-in) visitors". A test that
 * only proved the deny would stay green if the flag started denying EVERYONE — so
 * each flag is pinned in both directions.
 *
 * TENANCY: `medicines` is `only_tenants => ['ncda']`, so `module:medicines` 403s
 * in central context — every test runs inside an initialized `ncda` tenant.
 */
class PublicVisibilityApiTest extends TestCase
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

        AppSetting::query()->updateOrCreate(['key' => 'modules.medicines'], ['value_bool' => true]);

        // Tenancy init caches an app_settings snapshot under the tenant-scoped key
        // BEFORE the row above exists, so the mirror must be re-read or
        // `module:medicines` sees an uninstalled module.
        Settings::flushCache();
    }

    /**
     * Switch ONE flag off, leaving the other five at their defaults. Each test
     * flips exactly one, so a gate that accidentally keys off the wrong flag fails
     * rather than being masked by a neighbour that is also off.
     */
    private function withFlagOff(string $flag): void
    {
        MedicineCatalogSettings::savePublicVisibility(
            array_merge(MedicineCatalogSettings::defaultPublicVisibility(), [$flag => false])
        );
    }

    private function withFlagOn(string $flag): void
    {
        MedicineCatalogSettings::savePublicVisibility(
            array_merge(MedicineCatalogSettings::defaultPublicVisibility(), [$flag => true])
        );
    }

    // ── Flag 1: generic_library ──────────────────────────────────────────────

    public function test_flag_generic_library_off_refuses_anonymous_list_and_detail(): void
    {
        Generic::factory()->create(['slug' => 'furosemide', 'name' => 'Furosemide']);

        $this->withFlagOff('generic_library');

        $this->getJson('/api/v1/medicines/generics')
            ->assertForbidden()
            ->assertJsonPath('error.code', 'medicines_not_public');

        // The DETAIL route too — a per-slug read is the obvious way around a
        // list-only gate.
        $this->getJson('/api/v1/medicines/generics/furosemide')
            ->assertForbidden()
            ->assertJsonPath('error.code', 'medicines_not_public');
    }

    public function test_flag_generic_library_on_serves_anonymous_visitors(): void
    {
        Generic::factory()->create(['slug' => 'furosemide', 'name' => 'Furosemide']);

        $this->withFlagOn('generic_library');

        $this->getJson('/api/v1/medicines/generics')->assertOk()
            ->assertJsonPath('data.items.0.name', 'Furosemide');
    }

    public function test_generic_library_flag_never_gates_an_authenticated_viewer(): void
    {
        Generic::factory()->create(['slug' => 'furosemide', 'name' => 'Furosemide']);

        $this->withFlagOff('generic_library');

        // §7.3 gates ANONYMOUS visitors. With the flag off, a logged-in user must
        // still be served — otherwise switching the public library off would also
        // break the app for every signed-in member.
        Sanctum::actingAs(User::factory()->create());

        $this->getJson('/api/v1/medicines/generics')->assertOk()
            ->assertJsonPath('data.items.0.name', 'Furosemide');
    }

    // ── Flag 2: definitions ──────────────────────────────────────────────────

    public function test_flag_definitions_off_refuses_anonymous_glossary(): void
    {
        $this->withFlagOff('definitions');

        $this->getJson('/api/v1/medicines/definitions')
            ->assertForbidden()
            ->assertJsonPath('error.code', 'medicines_not_public');
    }

    public function test_flag_definitions_on_serves_the_glossary_as_a_flat_item_list(): void
    {
        Definition::query()->create([
            'group' => Definition::GROUP_LADDER,
            'level' => 4,
            'name' => ['en' => 'Generic'],
            'explanation' => ['en' => 'The molecule.'],
            'sort_order' => 4,
            'is_active' => true,
        ]);

        $this->withFlagOn('definitions');

        $r = $this->getJson('/api/v1/medicines/definitions')->assertOk();

        // Appendix B decision #3: flat items[], each row carrying group/level/sort_order.
        $r->assertJsonPath('data.items.0.name', 'Generic');
        $r->assertJsonPath('data.items.0.group', 'ladder');
        $r->assertJsonPath('data.items.0.level', 4);

        // Hybrid-JSON i18n: `name` is a {"en": …} MAP on the model. If the resource
        // ever emits the raw column the client's `json['name'] as String?` yields
        // null and the whole glossary renders blank — so pin the TYPE, not just the
        // value.
        $this->assertIsString($r->json('data.items.0.name'));
    }

    public function test_an_inactive_definition_is_not_served(): void
    {
        Definition::query()->create([
            'group' => Definition::GROUP_LADDER,
            'name' => ['en' => 'Retired term'],
            'explanation' => ['en' => 'Deactivated, not deleted.'],
            'sort_order' => 1,
            'is_active' => false,
        ]);

        $this->withFlagOn('definitions');

        $r = $this->getJson('/api/v1/medicines/definitions')->assertOk();

        // `is_active` is the glossary's stand-in for delete (the admin form offers
        // none), so it has to actually withhold the term from readers.
        $this->assertSame([], $r->json('data.items'));
    }

    // ── Flag 3: brands ───────────────────────────────────────────────────────

    public function test_flag_brands_off_refuses_anonymous_brand_list_and_detail(): void
    {
        $this->seedBrand();
        $this->withFlagOff('brands');

        $this->getJson('/api/v1/medicines/brands')->assertForbidden();
        $this->getJson('/api/v1/medicines/brands/lukast-4mg')->assertForbidden();
    }

    /**
     * THE flag that cannot be a route gate. `brands` also withholds the brand
     * sub-list EMBEDDED in a generic the viewer IS entitled to read — so this
     * asserts the rows are absent from a 200 response body, which is the only
     * thing that distinguishes a data gate from a view condition.
     */
    public function test_flag_brands_off_omits_brands_from_a_generic_detail_the_viewer_may_read(): void
    {
        $this->seedBrand();

        $this->withFlagOff('brands');

        $r = $this->getJson('/api/v1/medicines/generics/montelukast')->assertOk();

        $this->assertSame([], $r->json('data.brands'), 'brands[] must be empty when the flag is off.');
        $this->assertSame([], $r->json('data.medicines'), 'the deprecated medicines[] alias must be empty too.');

        // The brand name must not appear ANYWHERE in the payload — including in a
        // key nobody thought to check. This is the assertion that catches a future
        // author re-adding the rows under a third key.
        $this->assertStringNotContainsString('Lukast', $r->getContent());
    }

    public function test_flag_brands_off_omits_brand_count_from_the_generic_list(): void
    {
        $this->seedBrand();

        $this->withFlagOff('brands');

        $r = $this->getJson('/api/v1/medicines/generics')->assertOk();

        // OMITTED, not 0. `0` would assert that no brand exists — a false claim,
        // and a different one from "not telling you".
        $this->assertArrayNotHasKey('brand_count', $r->json('data.items.0'));
    }

    public function test_flag_brands_on_serves_brands_and_the_count(): void
    {
        $this->seedBrand();

        $this->withFlagOn('brands');

        $this->getJson('/api/v1/medicines/generics')->assertOk()
            ->assertJsonPath('data.items.0.brand_count', 1);

        $r = $this->getJson('/api/v1/medicines/generics/montelukast')->assertOk();
        $this->assertSame('Lukast 4mg', $r->json('data.brands.0.name'));
        // Appendix B decision #7 rules `brands[]` canonical, but the SHIPPED v1
        // build reads only `medicines[]` (generic_detail.dart:30) and is not
        // retired until Wave 5. Both must ship, or the live app blanks.
        $this->assertSame('Lukast 4mg', $r->json('data.medicines.0.name'));
    }

    // ── Flag 4: companies ────────────────────────────────────────────────────

    public function test_flag_companies_off_refuses_anonymous_company_list_and_detail(): void
    {
        Company::factory()->create(['name' => 'Magnus Pharma', 'slug' => 'magnus-pharma', 'is_active' => true]);

        $this->withFlagOff('companies');

        $this->getJson('/api/v1/medicines/companies')->assertForbidden();
        $this->getJson('/api/v1/medicines/companies/magnus-pharma')->assertForbidden();
    }

    public function test_flag_companies_on_serves_anonymous_visitors(): void
    {
        Company::factory()->create(['name' => 'Magnus Pharma', 'slug' => 'magnus-pharma', 'is_active' => true]);

        $this->withFlagOn('companies');

        $this->getJson('/api/v1/medicines/companies')->assertOk()
            ->assertJsonPath('data.items.0.name', 'Magnus Pharma');
    }

    // ── Flags 5 & 6 (supplier directory + phone) live in SuppliersApiTest ─────

    /**
     * `meta` carries NO §7.3 flag, deliberately — it is lookups only (unit names,
     * tier labels, the therapeutic tree) and holds no generic, brand, company or
     * supplier row, so none of the six flags has an opinion about it and the client
     * needs it to render even an empty state.
     *
     * This lives HERE and not in MedicineMetaTest because THAT class authenticates
     * in setUp, so an "anonymous" assertion there could not prove anonymity. This
     * class never calls Sanctum::actingAs unless a test asks for it.
     */
    public function test_meta_is_readable_anonymously(): void
    {
        $this->getJson('/api/v1/medicines/meta')->assertOk()
            ->assertJsonStructure(['data' => ['units', 'tiers', 'systems']]);
    }

    /**
     * Every §7.3 flag OFF must still leave `meta` readable: it is how the client
     * renders an honest empty state rather than an error screen.
     */
    public function test_meta_survives_every_visibility_flag_being_off(): void
    {
        MedicineCatalogSettings::savePublicVisibility(
            array_fill_keys(array_keys(MedicineCatalogSettings::defaultPublicVisibility()), false)
        );

        $this->getJson('/api/v1/medicines/meta')->assertOk();
    }

    // ── The non-negotiable regression: the picker must keep working ───────────

    /**
     * `GET medicines/search` is NOT in spec §10's endpoint list, and ADR + Recall
     * both reach it through the mobile app's MedicinePickerSheet. Wave 3 restructured
     * the whole route group around it, so this pins that it survived — unchanged,
     * still authenticated, still returning items.
     */
    public function test_medicines_search_still_works_for_the_adr_and_recall_picker(): void
    {
        $this->seedBrand();

        Sanctum::actingAs(User::factory()->create());

        $r = $this->getJson('/api/v1/medicines/search?q=Luk')->assertOk();

        $this->assertSame('Lukast 4mg', $r->json('data.items.0.name'));
    }

    /**
     * The picker's endpoint must NOT have been quietly widened while the browse
     * endpoints were made public. Wave 3 opens the catalog; it does not open this.
     */
    public function test_medicines_search_is_still_refused_anonymously(): void
    {
        $this->seedBrand();

        $this->getJson('/api/v1/medicines/search?q=Luk')->assertUnauthorized();
    }

    /**
     * The two legacy paths the SHIPPED v1 build calls
     * (medicine_api_repository.dart) still resolve, still behind sanctum. Deleting
     * or widening either would break the app in production.
     */
    public function test_the_v1_brand_list_and_detail_paths_survive_behind_sanctum(): void
    {
        $this->seedBrand();

        $this->getJson('/api/v1/medicines')->assertUnauthorized();

        Sanctum::actingAs(User::factory()->create());

        $this->getJson('/api/v1/medicines')->assertOk()
            ->assertJsonPath('data.items.0.name', 'Lukast 4mg');
        $this->getJson('/api/v1/medicines/lukast-4mg')->assertOk()
            ->assertJsonPath('data.name', 'Lukast 4mg');
    }

    /** A published brand ("Lukast 4mg") under a generic ("Montelukast"). */
    private function seedBrand(): Medicine
    {
        $generic = Generic::factory()->create(['name' => 'Montelukast', 'slug' => 'montelukast']);
        $company = Company::factory()->create(['name' => 'Magnus Pharma', 'slug' => 'magnus-pharma']);

        return Medicine::factory()->create([
            'name' => 'Lukast 4mg',
            'slug' => 'lukast-4mg',
            'generic_id' => $generic->id,
            'company_id' => $company->id,
            'status' => Medicine::STATUS_PUBLISHED,
            'is_active' => true,
        ]);
    }
}
