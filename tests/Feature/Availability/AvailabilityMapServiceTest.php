<?php

namespace Tests\Feature\Availability;

use App\Models\AvailabilityNetwork;
use App\Models\AvailabilitySubmission;
use App\Models\District;
use App\Models\Province;
use App\Services\Availability\AvailabilityMapService;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * Task 2 (Phase 3): AvailabilityMapService powers the public map's
 * per-district counts + per-district provider drill-down. Counts must only
 * reflect published + available submissions, be cached 5 minutes, and be
 * invalidated by bust() — mirrors LocationAnalyticsServiceTest's pattern for
 * TenantCache-backed aggregates.
 */
class AvailabilityMapServiceTest extends TestCase
{
    use RefreshDatabase;

    private District $kathmandu;

    private District $lalitpur;

    private AvailabilityNetwork $network;

    private int $businessIdSeq = 1;

    protected function setUp(): void
    {
        parent::setUp();

        $province = Province::create(['name_en' => 'Bagmati', 'is_active' => true]);

        $this->kathmandu = District::create([
            'province_id' => $province->id,
            'name_en' => 'Kathmandu',
            'name_ne' => 'काठमाडौं',
            'code' => 'KATHMANDU',
            'is_active' => true,
        ]);

        $this->lalitpur = District::create([
            'province_id' => $province->id,
            'name_en' => 'Lalitpur',
            'name_ne' => 'ललितपुर',
            'code' => 'LALITPUR',
            'is_active' => true,
        ]);

        $this->network = AvailabilityNetwork::factory()->create(['status' => 'published']);
    }

    private function makeSubmission(array $overrides = []): AvailabilitySubmission
    {
        return AvailabilitySubmission::create(array_merge([
            'network_id' => $this->network->id,
            'business_source' => 'business_listings',
            'business_id' => $this->businessIdSeq++,
            'business_name' => 'Test Pharmacy',
            'is_published' => true,
            'is_available' => true,
            'status' => 'approved',
        ], $overrides));
    }

    public function test_district_counts_only_includes_published_and_available_submissions(): void
    {
        // 2 published + available in Kathmandu.
        $this->makeSubmission(['district_id' => $this->kathmandu->id]);
        $this->makeSubmission(['district_id' => $this->kathmandu->id]);

        // 1 published + available in Lalitpur.
        $this->makeSubmission(['district_id' => $this->lalitpur->id]);

        // Published but NOT available -- excluded from counts.
        $this->makeSubmission(['district_id' => $this->kathmandu->id, 'is_available' => false]);

        // Pending (not published) -- excluded from counts.
        $this->makeSubmission([
            'district_id' => $this->kathmandu->id,
            'is_published' => false,
            'is_available' => null,
            'status' => 'pending',
        ]);

        $service = new AvailabilityMapService;

        $this->assertSame([
            'KATHMANDU' => 2,
            'LALITPUR' => 1,
        ], $service->districtCounts($this->network));
    }

    public function test_providers_for_district_returns_published_rows_available_first(): void
    {
        $this->makeSubmission(['district_id' => $this->kathmandu->id, 'business_name' => 'A Pharmacy']);
        $this->makeSubmission(['district_id' => $this->kathmandu->id, 'business_name' => 'B Pharmacy']);
        $this->makeSubmission([
            'district_id' => $this->kathmandu->id,
            'business_name' => 'C Pharmacy',
            'is_available' => false,
        ]);

        // Different district -- must not appear.
        $this->makeSubmission(['district_id' => $this->lalitpur->id, 'business_name' => 'Other District Pharmacy']);

        // Pending (not published) -- must not appear.
        $this->makeSubmission([
            'district_id' => $this->kathmandu->id,
            'business_name' => 'Pending Pharmacy',
            'is_published' => false,
            'is_available' => null,
            'status' => 'pending',
        ]);

        $service = new AvailabilityMapService;

        $providers = $service->providersForDistrict($this->network, 'KATHMANDU');

        $this->assertCount(3, $providers);
        $this->assertSame(
            ['A Pharmacy', 'B Pharmacy', 'C Pharmacy'],
            array_column($providers, 'business_name')
        );
        $this->assertTrue($providers[0]['is_available']);
        $this->assertTrue($providers[1]['is_available']);
        $this->assertFalse($providers[2]['is_available']);
        $this->assertSame('Kathmandu', $providers[0]['district_name']);
    }

    public function test_district_counts_are_cached_and_bust_invalidates_them(): void
    {
        $this->makeSubmission(['district_id' => $this->kathmandu->id]);
        $this->makeSubmission(['district_id' => $this->kathmandu->id]);

        $service = new AvailabilityMapService;

        $this->assertSame(['KATHMANDU' => 2], $service->districtCounts($this->network));

        // Add + publish another available Kathmandu submission directly,
        // bypassing the service (simulating a fresh moderation approval).
        $this->makeSubmission(['district_id' => $this->kathmandu->id]);

        // Still the stale cached value.
        $this->assertSame(['KATHMANDU' => 2], $service->districtCounts($this->network));

        $service->bust($this->network->id);

        // Cache invalidated -- recomputes to the fresh count.
        $this->assertSame(['KATHMANDU' => 3], $service->districtCounts($this->network));
    }
}
