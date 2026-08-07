<?php

namespace Tests\Feature\Events;

use App\Events\BusinessListingApproved;
use App\Events\BusinessListingRejected;
use App\Events\BusinessListingSubmitted;
use App\Models\BusinessListing;
use App\Models\District;
use App\Models\LocalLevel;
use App\Models\Province;
use Illuminate\Support\Facades\Event;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class BusinessListingNotificationEventTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // BusinessListingFactory looks up (does not create) location
        // reference rows, so seed one province/district/local-level chain.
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

    public function test_business_listing_submitted_event_can_be_dispatched(): void
    {
        Event::fake([BusinessListingSubmitted::class]);

        $listing = BusinessListing::factory()->create();
        BusinessListingSubmitted::dispatch($listing);

        Event::assertDispatched(BusinessListingSubmitted::class, function ($event) use ($listing) {
            return $event->listing->is($listing);
        });
    }

    public function test_business_listing_approved_event_can_be_dispatched(): void
    {
        Event::fake([BusinessListingApproved::class]);

        $listing = BusinessListing::factory()->create();
        BusinessListingApproved::dispatch($listing);

        Event::assertDispatched(BusinessListingApproved::class);
    }

    public function test_business_listing_rejected_event_carries_reason(): void
    {
        Event::fake([BusinessListingRejected::class]);

        $listing = BusinessListing::factory()->create();
        BusinessListingRejected::dispatch($listing, 'Incomplete documents');

        Event::assertDispatched(BusinessListingRejected::class, function ($event) {
            return $event->reason === 'Incomplete documents';
        });
    }
}
