<?php

namespace Tests\Feature\Availability;

use App\Models\AvailabilityNetwork;
use App\Models\AvailabilitySubmission;
use App\Models\District;
use App\Models\Province;
use App\Services\Availability\AvailabilityMapService;
use Carbon\Carbon;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * Task 1 (Phase 5): AvailabilityMapService report methods for the admin
 * analytics dashboard -- district coverage (gap analysis) and the
 * submission moderation funnel. Both cached 5 minutes per network and
 * invalidated by bust(), mirroring districtCounts()'s pattern (see
 * AvailabilityMapServiceTest).
 */
class AvailabilityReportsServiceTest extends TestCase
{
    use RefreshDatabase;

    private District $kathmandu;

    private District $lalitpur;

    private District $bhaktapur;

    private District $chitwan;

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

        $this->bhaktapur = District::create([
            'province_id' => $province->id,
            'name_en' => 'Bhaktapur',
            'name_ne' => 'भक्तपुर',
            'code' => 'BHAKTAPUR',
            'is_active' => true,
        ]);

        $this->chitwan = District::create([
            'province_id' => $province->id,
            'name_en' => 'Chitwan',
            'name_ne' => 'चितवन',
            'code' => 'CHITWAN',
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

    public function test_coverage_stats_computes_covered_and_gap_districts(): void
    {
        $submittedAt = Carbon::now()->subDays(2);

        // Published + available + approved in Kathmandu -- covered.
        $this->makeSubmission([
            'district_id' => $this->kathmandu->id,
            'submitted_at' => $submittedAt,
            'approved_at' => $submittedAt->copy()->addHours(5),
        ]);

        // Pending in Kathmandu -- Kathmandu is already covered by the
        // approved submission above; this must not double count it.
        $this->makeSubmission([
            'district_id' => $this->kathmandu->id,
            'is_published' => false,
            'is_available' => null,
            'status' => 'pending',
            'submitted_at' => Carbon::now(),
            'approved_at' => null,
        ]);

        // Rejected submission with a district set -- must not count as
        // covering Bhaktapur.
        $this->makeSubmission([
            'district_id' => $this->bhaktapur->id,
            'is_published' => false,
            'is_available' => false,
            'status' => 'rejected',
            'submitted_at' => Carbon::now(),
            'approved_at' => null,
            'rejected_at' => Carbon::now(),
        ]);

        $service = new AvailabilityMapService;

        $stats = $service->coverageStats($this->network);

        $this->assertSame(4, $stats['total_districts']);
        $this->assertSame(1, $stats['covered_districts']);
        $this->assertSame(25.0, $stats['coverage_pct']);

        $gapCodes = array_column($stats['gap_districts'], 'code');
        $this->assertNotContains('KATHMANDU', $gapCodes);
        $this->assertContains('LALITPUR', $gapCodes);
        $this->assertContains('BHAKTAPUR', $gapCodes);
        $this->assertContains('CHITWAN', $gapCodes);
        $this->assertCount(3, $stats['gap_districts']);

        $lalitpurGap = collect($stats['gap_districts'])->firstWhere('code', 'LALITPUR');
        $this->assertSame('Lalitpur', $lalitpurGap['name_en']);
        $this->assertSame('ललितपुर', $lalitpurGap['name_ne']);
    }

    public function test_submission_funnel_counts_by_status_and_avg_approval_hours(): void
    {
        $submittedAt = Carbon::now()->subDays(2);

        // Approved, with a 5-hour submitted->approved gap.
        $this->makeSubmission([
            'district_id' => $this->kathmandu->id,
            'submitted_at' => $submittedAt,
            'approved_at' => $submittedAt->copy()->addHours(5),
        ]);

        // Pending.
        $this->makeSubmission([
            'district_id' => $this->kathmandu->id,
            'is_published' => false,
            'is_available' => null,
            'status' => 'pending',
            'submitted_at' => Carbon::now(),
            'approved_at' => null,
        ]);

        // Rejected.
        $this->makeSubmission([
            'district_id' => $this->bhaktapur->id,
            'is_published' => false,
            'is_available' => false,
            'status' => 'rejected',
            'submitted_at' => Carbon::now(),
            'approved_at' => null,
            'rejected_at' => Carbon::now(),
        ]);

        $service = new AvailabilityMapService;

        $funnel = $service->submissionFunnel($this->network);

        $this->assertSame(1, $funnel['pending']);
        $this->assertSame(1, $funnel['approved']);
        $this->assertSame(1, $funnel['rejected']);
        $this->assertSame(3, $funnel['total']);
        $this->assertEqualsWithDelta(5.0, $funnel['avg_approval_hours'], 0.1);
    }

    public function test_submission_funnel_avg_approval_hours_is_null_when_no_approved_rows(): void
    {
        $this->makeSubmission([
            'district_id' => $this->kathmandu->id,
            'is_published' => false,
            'is_available' => null,
            'status' => 'pending',
            'submitted_at' => Carbon::now(),
            'approved_at' => null,
        ]);

        $service = new AvailabilityMapService;

        $funnel = $service->submissionFunnel($this->network);

        $this->assertSame(0, $funnel['approved']);
        $this->assertNull($funnel['avg_approval_hours']);
    }

    public function test_coverage_and_funnel_are_cached_and_bust_invalidates_them(): void
    {
        $submittedAt = Carbon::now()->subDays(1);

        $this->makeSubmission([
            'district_id' => $this->kathmandu->id,
            'submitted_at' => $submittedAt,
            'approved_at' => $submittedAt->copy()->addHours(5),
        ]);

        $service = new AvailabilityMapService;

        $stats = $service->coverageStats($this->network);
        $this->assertSame(1, $stats['covered_districts']);

        $funnel = $service->submissionFunnel($this->network);
        $this->assertSame(1, $funnel['approved']);
        $this->assertSame(1, $funnel['total']);

        // Add another published+available submission directly in Lalitpur,
        // bypassing the service (simulating a fresh moderation approval).
        $this->makeSubmission(['district_id' => $this->lalitpur->id]);

        // Still the stale cached values.
        $this->assertSame(1, $service->coverageStats($this->network)['covered_districts']);
        $this->assertSame(1, $service->submissionFunnel($this->network)['total']);

        $service->bust($this->network->id);

        // Cache invalidated -- recomputes to the fresh values.
        $this->assertSame(2, $service->coverageStats($this->network)['covered_districts']);
        $this->assertSame(2, $service->submissionFunnel($this->network)['total']);
    }
}
