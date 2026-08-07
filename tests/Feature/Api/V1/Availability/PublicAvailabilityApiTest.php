<?php

namespace Tests\Feature\Api\V1\Availability;

use App\Models\AppSetting;
use App\Models\AvailabilityNetwork;
use App\Models\AvailabilitySubmission;
use App\Models\File;
use App\Support\Settings\Settings;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Stancl\Tenancy\Middleware\InitializeTenancyByDomainOrSubdomain;
use Stancl\Tenancy\Middleware\PreventAccessFromCentralDomains;
use Tests\Concerns\InitializesNcdaTenant;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * Covers Phase 3 Task 5: the PUBLIC (no-auth) read API for the availability
 * map/list — the published-network index (`index`), the network header +
 * per-district counts (`show`) and the per-district provider drill-down
 * (`districts`). All three routes are module-gated (`availability_networks`)
 * but require no authentication, unlike the owner-facing counterpart in
 * MyAvailabilityApiTest.
 *
 * `index` powers the NCDA mobile home rail. Note its deliberate asymmetry with
 * `show`: an unpublished network 404s on `show`, but is merely ABSENT from
 * `index` — an empty catalogue is `{"items": []}` with a 200, never a 404, so
 * the mobile client can self-hide its section on an empty list.
 */
class PublicAvailabilityApiTest extends TestCase
{
    use InitializesNcdaTenant, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // Skip the tenancy domain guards (the test host isn't a real tenant
        // domain) and enable the module via the app_settings mirror that
        // CheckModuleEnabled/Settings::isModuleEnabled reads.
        $this->withoutMiddleware([
            PreventAccessFromCentralDomains::class,
            InitializeTenancyByDomainOrSubdomain::class,
        ]);

        // `availability_networks` is tenant-locked (`only_tenants => ['ncda']`
        // in config/modules.php), so Settings::isModuleEnabled() short-circuits
        // to FALSE in central context no matter what the app_settings mirror
        // says — every `module:availability_networks` route would 403. Binding
        // an `ncda`-slug tenant is what satisfies the allowlist. Must run
        // BEFORE enableModule(), whose Settings::flushCache() then clears the
        // tenant-scoped app_settings snapshot that tenancy init caches before
        // the mirror row exists (same ordering as MedicinesApiTest).
        $this->initializeNcdaTenant();

        $this->enableModule();
    }

    private function enableModule(bool $enabled = true): void
    {
        AppSetting::query()->updateOrCreate(
            ['key' => 'modules.availability_networks'],
            ['value_bool' => $enabled, 'value_string' => null, 'value_int' => null, 'value_json' => null],
        );

        Settings::flushCache();
    }

    /** FK-constrained columns need a real district row first (see MyAvailabilityApiTest::seedActiveListing). */
    private function seedDistrict(int $id = 7, string $code = 'KATHMANDU', bool $isActive = true): int
    {
        if (! DB::table('provinces')->where('id', 1)->exists()) {
            DB::table('provinces')->insert([
                'id' => 1,
                'name' => json_encode(['en' => 'Test Province']),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        if (! DB::table('districts')->where('id', $id)->exists()) {
            DB::table('districts')->insert([
                'id' => $id,
                'province_id' => 1,
                'code' => $code,
                'is_active' => $isActive,
                'name' => json_encode(['en' => ucfirst(strtolower($code))]),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        return $id;
    }

    /** A published + available provider in $districtId — the only state the public aggregates count. */
    private function seedPublishedProvider(AvailabilityNetwork $network, int $districtId, string $name = 'X'): void
    {
        AvailabilitySubmission::factory()->create([
            'network_id' => $network->id,
            'district_id' => $districtId,
            'business_name' => $name,
            'is_available' => true,
            'is_published' => true,
            'status' => 'approved',
        ]);
    }

    private function makePublishedNetworkWithSubmission(): AvailabilityNetwork
    {
        $network = AvailabilityNetwork::factory()->create(['status' => 'published']);
        $districtId = $this->seedDistrict();

        AvailabilitySubmission::factory()->create([
            'network_id' => $network->id,
            'district_id' => $districtId,
            'business_name' => 'X',
            'is_available' => true,
            'is_published' => true,
            'status' => 'approved',
        ]);

        return $network->fresh();
    }

    public function test_show_returns_network_and_district_counts_for_a_published_network(): void
    {
        $network = $this->makePublishedNetworkWithSubmission();

        $response = $this->getJson('/api/v1/availability/'.$network->slug);

        $response->assertOk()
            ->assertJsonPath('data.network.slug', $network->slug)
            ->assertJsonPath('data.counts.KATHMANDU', 1);
    }

    public function test_show_returns_404_for_a_draft_network(): void
    {
        $network = AvailabilityNetwork::factory()->create(['status' => 'draft']);

        $this->getJson('/api/v1/availability/'.$network->slug)->assertNotFound();
    }

    public function test_districts_returns_the_provider_list_for_a_district(): void
    {
        $network = $this->makePublishedNetworkWithSubmission();

        $response = $this->getJson('/api/v1/availability/'.$network->slug.'/districts/KATHMANDU');

        $response->assertOk()
            ->assertJsonPath('data.items.0.business_name', 'X');
    }

    public function test_show_returns_403_when_module_disabled(): void
    {
        $network = $this->makePublishedNetworkWithSubmission();
        $this->enableModule(false);

        $this->getJson('/api/v1/availability/'.$network->slug)->assertStatus(403);
    }

    public function test_index_lists_published_networks_with_coverage_counts(): void
    {
        $network = $this->makePublishedNetworkWithSubmission();

        $response = $this->getJson('/api/v1/availability');

        $response->assertOk()
            ->assertJsonPath('data.items.0.slug', $network->slug)
            // seedDistrict() inserts exactly one district, and districts.is_active
            // defaults to true, so coverageStats sees 1 active district, covered.
            ->assertJsonPath('data.items.0.districts_covered', 1)
            ->assertJsonPath('data.items.0.districts_total', 1)
            ->assertJsonPath('data.items.0.providers_available', 1)
            ->assertJsonPath('data.items.0.banner_url', null);
    }

    public function test_index_omits_draft_and_closed_networks(): void
    {
        AvailabilityNetwork::factory()->create(['status' => 'draft']);
        AvailabilityNetwork::factory()->create(['status' => 'closed']);

        $this->getJson('/api/v1/availability')
            ->assertOk()
            ->assertJsonCount(0, 'data.items');
    }

    public function test_index_returns_empty_items_when_nothing_is_published(): void
    {
        $this->getJson('/api/v1/availability')
            ->assertOk()
            ->assertExactJson(['data' => ['items' => []], 'meta' => [], 'error' => null]);
    }

    public function test_index_exposes_the_banner_url(): void
    {
        $file = File::factory()->create([
            'disk' => 'public',
            'path' => 'availability-banners/banner.jpg',
            'collection' => 'availability-banners',
        ]);
        AvailabilityNetwork::factory()->create([
            'status' => 'published',
            'banner_file_id' => $file->id,
        ]);

        $this->getJson('/api/v1/availability')
            ->assertOk()
            ->assertJsonPath(
                'data.items.0.banner_url',
                Storage::disk('public')->url('availability-banners/banner.jpg'),
            );
    }

    public function test_index_returns_the_nepali_title_when_lang_is_ne(): void
    {
        AvailabilityNetwork::factory()->create([
            'status' => 'published',
            'title_en' => 'Rabies Vaccine',
            'title_ne' => 'रेबिज खोप',
        ]);

        $this->getJson('/api/v1/availability?lang=ne')
            ->assertOk()
            ->assertJsonPath('data.items.0.title', 'रेबिज खोप');
    }

    public function test_index_returns_403_when_module_disabled(): void
    {
        $this->makePublishedNetworkWithSubmission();
        $this->enableModule(false);

        $this->getJson('/api/v1/availability')->assertStatus(403);
    }

    /**
     * REGRESSION: the three headline numbers must be drawn from ONE definition
     * of "the tenant's active geography", so they can never contradict one
     * another.
     *
     * Before the fix, `districts_covered`/`districts_total` came from
     * coverageStats() (active-only) while `providers_available` came from
     * districtCounts() (which ignored `districts.is_active`). An admin
     * deactivating a district that already held published providers
     * (LocationSettings::toggleDistrict) therefore produced a self-contradictory
     * rail: the deactivated district vanished from the denominator but its
     * providers were still counted, so a 1-active-district tenant reported
     * "1 of 1 districts - 3 pharmacies" when only 2 of those sit in an active
     * district.
     *
     * Needs TWO districts (one active, one not) with published providers in
     * EACH — which is exactly why no pre-existing test caught it: they all seed
     * a single district, and `districts.is_active` defaults to true.
     */
    public function test_index_headline_counts_ignore_providers_in_deactivated_districts(): void
    {
        $network = AvailabilityNetwork::factory()->create(['status' => 'published']);

        $active = $this->seedDistrict(7, 'KATHMANDU');
        $deactivated = $this->seedDistrict(8, 'LALITPUR', isActive: false);

        // 2 published providers in the ACTIVE district...
        $this->seedPublishedProvider($network, $active, 'Active Pharmacy A');
        $this->seedPublishedProvider($network, $active, 'Active Pharmacy B');

        // ...and 1 in the DEACTIVATED district, which must not be counted.
        $this->seedPublishedProvider($network, $deactivated, 'Deactivated-District Pharmacy');

        $this->getJson('/api/v1/availability')
            ->assertOk()
            // Only the active district exists as far as the public rail cares.
            ->assertJsonPath('data.items.0.districts_total', 1)
            ->assertJsonPath('data.items.0.districts_covered', 1)
            // 2, NOT 3 -- the deactivated district's provider is excluded, so
            // the numerator agrees with the denominator it is reported against.
            ->assertJsonPath('data.items.0.providers_available', 2);
    }

    /**
     * REGRESSION (the reported symptom, in its purest form): when the ONLY
     * providers sit in a deactivated district, the rail must read
     * "0 of 1 districts - 0 providers", never "0 of 1 districts - 1 provider".
     */
    public function test_index_reports_zero_providers_when_every_provider_sits_in_a_deactivated_district(): void
    {
        $network = AvailabilityNetwork::factory()->create(['status' => 'published']);

        $this->seedDistrict(7, 'KATHMANDU');
        $deactivated = $this->seedDistrict(8, 'LALITPUR', isActive: false);

        $this->seedPublishedProvider($network, $deactivated, 'Deactivated-District Pharmacy');

        $this->getJson('/api/v1/availability')
            ->assertOk()
            ->assertJsonPath('data.items.0.districts_total', 1)
            ->assertJsonPath('data.items.0.districts_covered', 0)
            ->assertJsonPath('data.items.0.providers_available', 0);
    }
}
