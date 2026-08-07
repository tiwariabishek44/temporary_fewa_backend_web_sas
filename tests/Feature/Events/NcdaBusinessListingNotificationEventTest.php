<?php

namespace Tests\Feature\Events;

use App\Events\NcdaBusinessListingApproved;
use App\Events\NcdaBusinessListingRejected;
use App\Events\NcdaBusinessListingSubmitted;
use App\Models\District;
use App\Models\LocalLevel;
use App\Models\NcdaBusinessListing;
use App\Models\Province;
use Illuminate\Support\Facades\Event;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class NcdaBusinessListingNotificationEventTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // NcdaBusinessListingFactory looks up (does not create) location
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
        Event::fake([NcdaBusinessListingSubmitted::class]);

        $listing = NcdaBusinessListing::factory()->create();
        NcdaBusinessListingSubmitted::dispatch($listing);

        Event::assertDispatched(NcdaBusinessListingSubmitted::class, function ($event) use ($listing) {
            return $event->listing->is($listing);
        });
    }

    public function test_business_listing_approved_event_can_be_dispatched(): void
    {
        Event::fake([NcdaBusinessListingApproved::class]);

        $listing = NcdaBusinessListing::factory()->create();
        NcdaBusinessListingApproved::dispatch($listing);

        Event::assertDispatched(NcdaBusinessListingApproved::class);
    }

    public function test_business_listing_rejected_event_carries_reason(): void
    {
        Event::fake([NcdaBusinessListingRejected::class]);

        $listing = NcdaBusinessListing::factory()->create();
        NcdaBusinessListingRejected::dispatch($listing, 'Incomplete documents');

        Event::assertDispatched(NcdaBusinessListingRejected::class, function ($event) {
            return $event->reason === 'Incomplete documents';
        });
    }
}
