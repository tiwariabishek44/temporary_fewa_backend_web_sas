<?php

namespace Tests\Feature\Availability;

use App\Models\AppSetting;
use App\Models\AvailabilityNetwork;
use App\Models\AvailabilitySubmission;
use App\Models\District;
use App\Models\Province;
use Stancl\Tenancy\Middleware\InitializeTenancyByDomainOrSubdomain;
use Stancl\Tenancy\Middleware\PreventAccessFromCentralDomains;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * Phase 3, Task 4: the lazy per-district drill-down AJAX endpoint at
 * /availability/{slug}/districts/{code}, which powers the Task-3 map's
 * click-to-expand district panel (JS is browser-smoke-verified at the phase
 * gate, not unit-tested here — see resources/js/availability-public.js).
 */
class PublicAvailabilityDrillTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // Tenant web routes are domain-restricted; skip the tenancy guards so
        // route + controller logic can run in isolation (see MyAvailabilityApiTest).
        $this->withoutMiddleware([
            PreventAccessFromCentralDomains::class,
            InitializeTenancyByDomainOrSubdomain::class,
        ]);

        // Enable the availability_networks module via the app_settings mirror
        // that CheckModuleEnabled reads — required because there's no tenant
        // context in this test (tenancy middleware skipped above) so the
        // module-gate fails closed without this row.
        AppSetting::query()->updateOrCreate(
            ['key' => 'modules.availability_networks'],
            ['value_bool' => true, 'value_string' => null, 'value_int' => null, 'value_json' => null],
        );

        // Flush the tenant-scoped Settings cache so this test reads the
        // module-enable state fresh from the AppSetting just written.
        \App\Support\Settings\Settings::flushCache();
    }

    private function makeKathmanduDistrict(): District
    {
        $province = Province::create(['name_en' => 'Bagmati', 'is_active' => true]);

        return District::create([
            'province_id' => $province->id,
            'name_en' => 'Kathmandu',
            'name_ne' => 'काठमाडौं',
            'code' => 'KATHMANDU',
            'is_active' => true,
        ]);
    }

    public function test_districts_returns_the_published_available_providers_in_that_district(): void
    {
        $district = $this->makeKathmanduDistrict();
        $network = AvailabilityNetwork::factory()->create(['status' => 'published']);

        AvailabilitySubmission::create([
            'network_id' => $network->id,
            'business_source' => 'business_listings',
            'business_id' => 1,
            'business_name' => 'City Pharmacy',
            'district_id' => $district->id,
            'is_published' => true,
            'is_available' => true,
            'status' => 'approved',
        ]);

        $response = $this->getJson('/availability/'.$network->slug.'/districts/KATHMANDU');

        $response->assertOk()
            ->assertJsonPath('items.0.business_name', 'City Pharmacy')
            ->assertJsonPath('items.0.is_available', true);
    }

    public function test_districts_404s_for_a_draft_network(): void
    {
        $district = $this->makeKathmanduDistrict();
        $network = AvailabilityNetwork::factory()->create(['status' => 'draft']);

        AvailabilitySubmission::create([
            'network_id' => $network->id,
            'business_source' => 'business_listings',
            'business_id' => 1,
            'business_name' => 'City Pharmacy',
            'district_id' => $district->id,
            'is_published' => true,
            'is_available' => true,
            'status' => 'approved',
        ]);

        $this->getJson('/availability/'.$network->slug.'/districts/KATHMANDU')->assertNotFound();
    }

    public function test_districts_returns_empty_items_for_an_unknown_code(): void
    {
        $this->makeKathmanduDistrict();
        $network = AvailabilityNetwork::factory()->create(['status' => 'published']);

        $response = $this->getJson('/availability/'.$network->slug.'/districts/ZZZZ');

        $response->assertOk()->assertJsonCount(0, 'items');
    }
}
