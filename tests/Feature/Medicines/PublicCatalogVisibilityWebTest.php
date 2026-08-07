<?php

namespace Tests\Feature\Medicines;

use App\Models\AppSetting;
use App\Models\Company;
use App\Models\Generic;
use App\Models\Medicine;
use App\Models\MedicineClaim;
use App\Models\NcdaBusinessCategory;
use App\Models\NcdaBusinessListing;
use App\Models\User;
use App\Services\Medicines\MedicineCatalogSettings;
use App\Support\Settings\Settings;
use Illuminate\Support\Facades\Cache;
use Stancl\Tenancy\Middleware\InitializeTenancyByDomainOrSubdomain;
use Stancl\Tenancy\Middleware\PreventAccessFromCentralDomains;
use Tests\Concerns\InitializesNcdaTenant;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * Wave 3 — the §7.3 visibility flags on the PUBLIC WEBSITE, over real HTTP.
 *
 * ## Why this file exists alongside PublicVisibilityApiTest
 * The two surfaces share `CatalogVisibility`, but they do NOT share their route
 * definitions — the web gates live in routes/tenant-web.php and the API gates in
 * routes/tenant-api.php. A flag correctly wired on the API says nothing about the
 * web page. And per the spec's own testing notes, a component/controller test can
 * never prove a ROUTE gate exists: route middleware only runs over HTTP. So every
 * assertion here is a real request.
 *
 * ## Web refuses with 404, not 403
 * Deliberate, and the same choice CheckModuleEnabled made one layer up. To an
 * anonymous visitor of a tenant that switched the library off, the page genuinely
 * does not exist — and a 404 tells them nothing about whether the underlying row
 * does, so the gate is not an existence oracle.
 *
 * Harness (copied from PublicDefinitionsPageTest): localhost is a central domain,
 * so the tenancy middleware is skipped and the module is toggled through the
 * `modules.medicines` AppSetting. The initialized `ncda` tenant is NOT optional —
 * `medicines` is `only_tenants => ['ncda']`, so every `module:medicines` route 404s
 * in central context and this whole file would pass its deny tests for entirely the
 * wrong reason.
 */
class PublicCatalogVisibilityWebTest extends TestCase
{
    use InitializesNcdaTenant, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutMiddleware([
            PreventAccessFromCentralDomains::class,
            InitializeTenancyByDomainOrSubdomain::class,
        ]);

        Cache::flush();
        Settings::flushCache();

        $this->initializeNcdaTenant();

        AppSetting::query()->updateOrCreate(
            ['key' => 'modules.medicines'],
            ['value_bool' => true, 'value_string' => null, 'value_int' => null, 'value_json' => null],
        );
        Settings::flushCache();
    }

    private function setVisibility(array $overrides): void
    {
        MedicineCatalogSettings::savePublicVisibility(
            array_merge(MedicineCatalogSettings::defaultPublicVisibility(), $overrides)
        );
    }

    private function seedBrand(): Medicine
    {
        $generic = Generic::factory()->create(['name' => 'Montelukast', 'slug' => 'montelukast']);
        $company = Company::factory()->create(['name' => 'Magnus Pharma', 'slug' => 'magnus-pharma', 'is_active' => true]);

        return Medicine::factory()->create([
            'name' => 'Lukast 4mg',
            'slug' => 'lukast-4mg',
            'generic_id' => $generic->id,
            'company_id' => $company->id,
            'status' => Medicine::STATUS_PUBLISHED,
            'is_active' => true,
        ]);
    }

    // ── The five page-level flags, each proven over HTTP ──────────────────────

    public function test_generic_library_flag_gates_the_library_and_the_generic_page(): void
    {
        $this->seedBrand();

        $this->setVisibility(['generic_library' => false]);
        $this->get('/medicines')->assertNotFound();
        $this->get('/medicines/generics/montelukast')->assertNotFound();

        $this->setVisibility(['generic_library' => true]);
        $this->get('/medicines')->assertOk();
        $this->get('/medicines/generics/montelukast')->assertOk();
    }

    public function test_definitions_flag_gates_the_glossary_page(): void
    {
        $this->setVisibility(['definitions' => false]);
        $this->get('/medicines/definitions')->assertNotFound();

        $this->setVisibility(['definitions' => true]);
        $this->get('/medicines/definitions')->assertOk();
    }

    public function test_brands_flag_gates_the_brand_page(): void
    {
        $this->seedBrand();

        $this->setVisibility(['brands' => false]);
        $this->get('/medicines/lukast-4mg')->assertNotFound();

        $this->setVisibility(['brands' => true]);
        $this->get('/medicines/lukast-4mg')->assertOk();
    }

    public function test_companies_flag_gates_the_company_page(): void
    {
        $this->seedBrand();

        $this->setVisibility(['companies' => false]);
        $this->get('/medicines/companies/magnus-pharma')->assertNotFound();

        $this->setVisibility(['companies' => true]);
        $this->get('/medicines/companies/magnus-pharma')->assertOk();
    }

    public function test_supplier_directory_flag_gates_the_suppliers_page(): void
    {
        $this->seedBrand();

        $this->setVisibility(['supplier_directory' => false]);
        $this->get('/medicines/lukast-4mg/suppliers')->assertNotFound();

        $this->setVisibility(['supplier_directory' => true]);
        $this->get('/medicines/lukast-4mg/suppliers')->assertOk();
    }

    /**
     * ROUTE ORDER. `/{slug}/suppliers` and `/generics/{slug}` are both two-segment
     * patterns, so `/medicines/generics/montelukast` could be matched by the
     * suppliers route with slug="generics" if the two were ever reordered.
     */
    public function test_the_generic_page_is_not_swallowed_by_the_suppliers_route(): void
    {
        $this->seedBrand();
        $this->setVisibility(['generic_library' => true, 'supplier_directory' => true]);

        $this->get('/medicines/generics/montelukast')->assertOk();

        $this->assertSame(
            'frontend.medicines.generic',
            app('router')->current()?->getName(),
            'The generic page must win over the /{slug}/suppliers pattern.',
        );
    }

    // ── The `brands` sub-list gate — a 200 page that must not contain the rows ──

    /**
     * The one flag that cannot be a route gate: a generic page the viewer IS
     * entitled to must still withhold its brands. Asserting on the BODY of a 200 is
     * the only thing that distinguishes a data gate from a `@if` in a view.
     */
    public function test_brands_flag_off_removes_brands_from_the_generic_page_body(): void
    {
        $this->seedBrand();
        $this->setVisibility(['generic_library' => true, 'brands' => false]);

        $response = $this->get('/medicines/generics/montelukast')->assertOk();

        $response->assertSee('Montelukast');
        $response->assertDontSee('Lukast 4mg');
        $response->assertDontSee('data-generic-brands', false);
    }

    public function test_brands_flag_off_removes_the_catalog_from_a_company_page_that_is_still_public(): void
    {
        $this->seedBrand();

        // `companies` ON, `brands` OFF — a legitimate combination, and the reason
        // they are two flags. The page exists; its catalog does not.
        $this->setVisibility(['companies' => true, 'brands' => false]);

        $response = $this->get('/medicines/companies/magnus-pharma')->assertOk();

        $response->assertSee('Magnus Pharma');
        $response->assertDontSee('Lukast 4mg');
        $response->assertSee('data-brands-withheld', false);
    }

    public function test_the_suppliers_cta_is_hidden_when_the_directory_is_not_public(): void
    {
        $this->seedBrand();
        $this->setVisibility(['brands' => true, 'supplier_directory' => false]);

        // A CTA pointing at a page that 404s for this viewer is worse than no CTA.
        $this->get('/medicines/lukast-4mg')->assertOk()
            ->assertDontSee('data-suppliers-link', false);

        $this->setVisibility(['brands' => true, 'supplier_directory' => true]);
        $this->get('/medicines/lukast-4mg')->assertOk()
            ->assertSee('data-suppliers-link', false);
    }

    // ── The phone gate, on the web page ──────────────────────────────────────

    public function test_supplier_phone_is_withheld_from_the_page_body_when_login_is_required(): void
    {
        $medicine = $this->seedBrand();
        $phone = '+9779812345678';

        $category = NcdaBusinessCategory::factory()->create([
            'name_en' => 'Wholesaler / Supplier',
            'slug' => MedicineCatalogSettings::CATEGORY_WHOLESALER,
        ]);

        $listing = NcdaBusinessListing::factory()->create([
            'business_name' => 'Everest Distributors',
            'phone_primary' => $phone,
            'category_id' => $category->id,
            'status' => NcdaBusinessListing::STATUS_ACTIVE,
            'province_id' => null, 'district_id' => null, 'local_level_id' => null,
        ]);

        MedicineClaim::factory()->create([
            'medicine_id' => $medicine->id,
            'business_listing_id' => $listing->id,
            'business_source' => 'ncda_business_listings',
            'business_name' => $listing->business_name,
            'user_id' => $listing->user_id,
            'status' => MedicineClaim::STATUS_APPROVED,
            'is_available' => true,
            'approved_at' => now(),
        ]);

        $this->setVisibility(['supplier_directory' => true, 'supplier_phone_requires_login' => true]);

        $anonymous = $this->get('/medicines/lukast-4mg/suppliers')->assertOk();
        // The list renders; the number does not appear in the HTML at all.
        $anonymous->assertSee('Everest Distributors');
        $anonymous->assertDontSee($phone);
        // ...and the visitor is told to log in, NOT that there is no number.
        $anonymous->assertSee('data-contacts-require-login', false);

        // Logging in satisfies the flag — it is named "requires login", after all.
        $this->actingAs(User::factory()->create(), 'web');

        $authed = $this->get('/medicines/lukast-4mg/suppliers')->assertOk();
        $authed->assertSee($phone);
        $authed->assertDontSee('data-contacts-require-login', false);
    }
}
