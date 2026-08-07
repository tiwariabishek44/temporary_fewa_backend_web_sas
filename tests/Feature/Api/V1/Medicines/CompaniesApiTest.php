<?php

namespace Tests\Feature\Api\V1\Medicines;

use App\Models\AppSetting;
use App\Models\Company;
use App\Models\Medicine;
use App\Models\MedicinePrice;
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
class CompaniesApiTest extends TestCase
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
        Company::factory()->count(3)->create();
        $r = $this->getJson('/api/v1/medicines/companies')->assertOk();
        $r->assertJsonStructure(['data' => ['items']]);
    }

    public function test_filter_by_country(): void
    {
        Company::factory()->create(['name' => 'A', 'country' => 'NP']);
        Company::factory()->create(['name' => 'B', 'country' => 'IN']);

        $r = $this->getJson('/api/v1/medicines/companies?country=NP')->assertOk();
        $this->assertCount(1, $r->json('data.items'));
    }

    public function test_detail_by_slug(): void
    {
        $c = Company::factory()->create(['name' => 'Cipla', 'slug' => 'cipla']);
        $r = $this->getJson('/api/v1/medicines/companies/cipla')->assertOk();
        $r->assertJsonPath('data.name', 'Cipla');
    }

    /**
     * REGRESSION (2026-07-14), same class of bug as GenericsApiTest's:
     * `GET medicines/companies/{slug}` eager-loads the company's brands and used
     * to nest `'form:id,name'`. `form` retired with `medicines.form_id`, so the
     * endpoint 500s as soon as a company actually HAS a brand — which every test
     * above it avoided, so all of them stayed green through the bug.
     */
    public function test_show_loads_brands_with_their_tier_prices(): void
    {
        $company = Company::factory()->create(['name' => 'Magnus Pharma', 'slug' => 'magnus-pharma']);

        $medicine = Medicine::factory()->create([
            'name' => 'Lukast 4mg',
            'company_id' => $company->id,
        ]);

        MedicinePrice::factory()->tier('mrp')->create([
            'medicine_id' => $medicine->id,
            'unit_id' => Unit::factory()->named('Tablet')->create()->id,
            'qty' => 1,
            'price_npr' => '7.00',
        ]);

        $r = $this->getJson('/api/v1/medicines/companies/magnus-pharma')->assertOk();

        $this->assertContains('Lukast 4mg', collect($r->json('data.medicines'))->pluck('name')->all());
        $this->assertSame(1, $r->json('data.medicine_count'));
    }

    /** medicine_count must not be inflated by drafts or pending submissions. */
    public function test_medicine_count_counts_only_published_brands(): void
    {
        $company = Company::factory()->create(['slug' => 'acme-pharma']);

        Medicine::factory()->create(['company_id' => $company->id]);
        Medicine::factory()->draft()->create(['company_id' => $company->id]);
        Medicine::factory()->pending()->create(['company_id' => $company->id, 'is_active' => true]);

        $r = $this->getJson('/api/v1/medicines/companies/acme-pharma')->assertOk();

        $this->assertSame(1, $r->json('data.medicine_count'));
        $this->assertCount(1, $r->json('data.medicines'));
    }
}
