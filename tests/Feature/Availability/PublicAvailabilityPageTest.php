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
 * Phase 3, Task 3: the public web page at /availability/{slug} — a
 * server-rendered Nepal district choropleth (shaded by approved-available
 * provider count, via AvailabilityMapService from Task 2) + a district-wise
 * list. Also covers the /availability index of published networks.
 */
class PublicAvailabilityPageTest extends TestCase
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

    public function test_show_renders_the_published_network_with_the_choropleth_map(): void
    {
        $network = AvailabilityNetwork::factory()->create(['status' => 'published']);

        $response = $this->get('/availability/'.$network->slug);

        $response->assertOk()
            ->assertSee($network->title_en)
            ->assertSee('<svg', false);
    }

    public function test_show_404s_for_a_draft_network(): void
    {
        $network = AvailabilityNetwork::factory()->create(['status' => 'draft']);

        $this->get('/availability/'.$network->slug)->assertNotFound();
    }

    public function test_show_404s_for_an_unknown_slug(): void
    {
        $this->get('/availability/nonexistent-slug')->assertNotFound();
    }

    public function test_show_lists_the_district_summary_with_the_available_count(): void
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

        $response = $this->get('/availability/'.$network->slug);

        $response->assertOk()
            ->assertSee('Kathmandu')
            ->assertSee('1 available', false);
    }

    public function test_index_lists_published_networks_and_omits_drafts(): void
    {
        $published = AvailabilityNetwork::factory()->create(['status' => 'published']);
        $draft = AvailabilityNetwork::factory()->create(['status' => 'draft']);

        $response = $this->get('/availability');

        $response->assertOk()
            ->assertSee($published->title_en)
            ->assertDontSee($draft->title_en);
    }
}
