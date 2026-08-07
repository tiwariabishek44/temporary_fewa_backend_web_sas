<?php

namespace Tests\Feature\Availability;

use App\Events\BusinessListingDeleted;
use App\Listeners\ScrubAvailabilityOnBusinessDeleted;
use App\Models\AvailabilityAuditLog;
use App\Models\AvailabilityNetwork;
use App\Models\AvailabilitySubmission;
use App\Models\BusinessListing;
use App\Models\District;
use App\Models\LocalLevel;
use App\Models\Province;
use App\Services\BusinessDirectory\ListingService;
use Illuminate\Support\Facades\Event;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * Task 1 (Phase 3): when a business_listings row is HARD-deleted, its
 * availability submission(s) — the row has no owning listing left to point
 * back to — should be scrubbed (deleted, not merely unpublished) with a
 * system audit trail. Mirrors the Phase 2 UnpublishOnUnlistTest pattern.
 */
class ScrubOnDeleteTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // Minimal location fixtures required by the BusinessListing factory FKs
        // (only needed for test (b), which goes through ListingService).
        $province = Province::create(['name_en' => 'Bagmati', 'is_active' => true]);
        $district = District::create([
            'province_id' => $province->id,
            'name_en' => 'Kathmandu',
            'is_active' => true,
        ]);
        LocalLevel::create([
            'district_id' => $district->id,
            'name_en' => 'Kathmandu Metropolitan City',
            'type' => 'metropolitan',
            'is_active' => true,
        ]);
    }

    public function test_handle_deletes_matching_submission_and_writes_audit_row_but_other_business_survives(): void
    {
        $network = AvailabilityNetwork::factory()->create();

        $matching = AvailabilitySubmission::create([
            'network_id' => $network->id,
            'business_source' => 'business_listings',
            'business_id' => 123,
            'business_name' => 'Matching Business',
            'is_published' => true,
            'is_available' => true,
            'status' => 'approved',
        ]);

        $other = AvailabilitySubmission::create([
            'network_id' => $network->id,
            'business_source' => 'business_listings',
            'business_id' => 456,
            'business_name' => 'Other Business',
            'is_published' => true,
            'is_available' => true,
            'status' => 'approved',
        ]);

        (new ScrubAvailabilityOnBusinessDeleted)->handle(new BusinessListingDeleted(123));

        $this->assertDatabaseMissing('availability_submissions', ['id' => $matching->id]);

        $this->assertDatabaseHas('availability_audit_logs', [
            'submission_id' => $matching->id,
            'network_id' => $network->id,
            'action' => AvailabilityAuditLog::ACTION_SCRUBBED,
            'actor_type' => AvailabilityAuditLog::ACTOR_SYSTEM,
        ]);

        $auditRow = AvailabilityAuditLog::where('submission_id', $matching->id)->first();
        $this->assertSame('business_deleted', $auditRow->meta['reason'] ?? null);

        // The other business's submission survives untouched.
        $this->assertDatabaseHas('availability_submissions', ['id' => $other->id]);
        $this->assertTrue((bool) $other->refresh()->is_published);
    }

    public function test_listing_service_delete_dispatches_business_listing_deleted_event(): void
    {
        Event::fake([BusinessListingDeleted::class]);

        $listing = BusinessListing::factory()->create([
            'status' => BusinessListing::STATUS_ACTIVE,
        ]);
        $listingId = $listing->id;

        app(ListingService::class)->delete($listing);

        Event::assertDispatched(BusinessListingDeleted::class, function (BusinessListingDeleted $event) use ($listingId) {
            return $event->listingId === $listingId;
        });
    }
}
