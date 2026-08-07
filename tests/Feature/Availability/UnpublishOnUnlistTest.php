<?php

namespace Tests\Feature\Availability;

use App\Events\BusinessListingUnlisted;
use App\Listeners\UnpublishAvailabilityOnBusinessUnlisted;
use App\Models\AdminUser;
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
 * Task 10+11: when a business_listings row is unlisted, its published
 * availability submission(s) should be unpublished with a system audit
 * trail — so a business the directory no longer lists doesn't linger on the
 * public availability map/list.
 */
class UnpublishOnUnlistTest extends TestCase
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

    private function businessListingWithId(int $id): BusinessListing
    {
        // The listener only ever reads $listing->id; constructing a detached
        // model with just the id set avoids needing a full factory row (and
        // 'id' isn't mass-assignable via $fillable, so it's set directly).
        $listing = new BusinessListing;
        $listing->id = $id;

        return $listing;
    }

    public function test_handle_unpublishes_matching_submission_and_writes_audit_row(): void
    {
        $network = AvailabilityNetwork::factory()->create();

        $matching = AvailabilitySubmission::factory()->create([
            'network_id' => $network->id,
            'business_source' => 'business_listings',
            'business_id' => 123,
            'is_published' => true,
            'is_available' => true,
            'status' => 'approved',
        ]);

        $other = AvailabilitySubmission::factory()->create([
            'network_id' => $network->id,
            'business_source' => 'business_listings',
            'business_id' => 456,
            'is_published' => true,
            'is_available' => true,
            'status' => 'approved',
        ]);

        (new UnpublishAvailabilityOnBusinessUnlisted)->handle(
            new BusinessListingUnlisted($this->businessListingWithId(123))
        );

        $this->assertFalse((bool) $matching->refresh()->is_published);
        $this->assertTrue((bool) $other->refresh()->is_published);

        $this->assertDatabaseHas('availability_audit_logs', [
            'submission_id' => $matching->id,
            'network_id' => $network->id,
            'action' => AvailabilityAuditLog::ACTION_UNPUBLISH,
            'actor_type' => AvailabilityAuditLog::ACTOR_SYSTEM,
        ]);

        $this->assertDatabaseMissing('availability_audit_logs', [
            'submission_id' => $other->id,
            'action' => AvailabilityAuditLog::ACTION_UNPUBLISH,
        ]);
    }

    public function test_handle_ignores_submissions_from_a_different_source_with_same_business_id(): void
    {
        $network = AvailabilityNetwork::factory()->create();

        $ncdaSourced = AvailabilitySubmission::factory()->create([
            'network_id' => $network->id,
            'business_source' => 'ncda_business_listings',
            'business_id' => 123,
            'is_published' => true,
            'is_available' => true,
            'status' => 'approved',
        ]);

        (new UnpublishAvailabilityOnBusinessUnlisted)->handle(
            new BusinessListingUnlisted($this->businessListingWithId(123))
        );

        $this->assertTrue((bool) $ncdaSourced->refresh()->is_published);
    }

    public function test_listing_service_unlist_dispatches_business_listing_unlisted_event(): void
    {
        Event::fake([BusinessListingUnlisted::class]);

        $listing = BusinessListing::factory()->create([
            'status' => BusinessListing::STATUS_ACTIVE,
        ]);
        $admin = AdminUser::factory()->create();

        app(ListingService::class)->unlist($listing, $admin, 'Test reason');

        Event::assertDispatched(BusinessListingUnlisted::class, function (BusinessListingUnlisted $event) use ($listing) {
            return $event->listing->id === $listing->id;
        });
    }
}
