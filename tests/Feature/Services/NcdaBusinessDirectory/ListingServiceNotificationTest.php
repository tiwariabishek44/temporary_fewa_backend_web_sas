<?php

namespace Tests\Feature\Services\NcdaBusinessDirectory;

use App\Events\NcdaBusinessListingApproved;
use App\Events\NcdaBusinessListingRejected;
use App\Events\NcdaBusinessListingSubmitted;
use App\Models\AdminUser;
use App\Models\AppSetting;
use App\Models\District;
use App\Models\LocalLevel;
use App\Models\NcdaBusinessListing;
use App\Models\Province;
use App\Models\User;
use App\Services\NcdaBusinessDirectory\ListingService;
use Illuminate\Support\Facades\Event;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class ListingServiceNotificationTest extends TestCase
{
    use RefreshDatabase;

    private Province $province;

    private District $district;

    private LocalLevel $local;

    protected function setUp(): void
    {
        parent::setUp();

        $province = Province::create(['name_en' => 'Bagmati', 'is_active' => true]);
        $district = District::create([
            'province_id' => $province->id,
            'name_en' => 'Kathmandu',
            'is_active' => true,
        ]);
        $local = LocalLevel::create([
            'district_id' => $district->id,
            'name_en' => 'Kathmandu Metropolitan City',
            'type' => 'metropolitan',
            'is_active' => true,
        ]);

        AppSetting::create([
            'key' => 'ncda_business_directory',
            'value_json' => [
                'location_required_depth' => 'local_level',
                'gps_enabled' => false,
                'auto_approve' => false,
            ],
        ]);

        $this->province = $province;
        $this->district = $district;
        $this->local = $local;
    }

    private function listingAttributes(): array
    {
        return [
            'business_name' => 'Acme Traders',
            'phone_primary' => '9800000000',
            'province_id' => $this->province->id,
            'district_id' => $this->district->id,
            'local_level_id' => $this->local->id,
        ];
    }

    public function test_submit_dispatches_business_listing_submitted_event(): void
    {
        Event::fake([NcdaBusinessListingSubmitted::class]);
        $user = User::factory()->create();

        app(ListingService::class)->submit($user, $this->listingAttributes());

        Event::assertDispatched(NcdaBusinessListingSubmitted::class);
    }

    public function test_approve_dispatches_business_listing_approved_event(): void
    {
        Event::fake([NcdaBusinessListingApproved::class]);
        $user = User::factory()->create();
        $admin = AdminUser::factory()->create();
        $listing = NcdaBusinessListing::factory()->create([
            'user_id' => $user->id,
            'status' => NcdaBusinessListing::STATUS_PENDING,
        ]);

        app(ListingService::class)->approve($listing, $admin);

        Event::assertDispatched(NcdaBusinessListingApproved::class);
    }

    public function test_reject_dispatches_business_listing_rejected_event_with_reason(): void
    {
        Event::fake([NcdaBusinessListingRejected::class]);
        $user = User::factory()->create();
        $admin = AdminUser::factory()->create();
        $listing = NcdaBusinessListing::factory()->create([
            'user_id' => $user->id,
            'status' => NcdaBusinessListing::STATUS_PENDING,
        ]);

        app(ListingService::class)->reject($listing, $admin, 'Incomplete');

        Event::assertDispatched(NcdaBusinessListingRejected::class, function ($event) {
            return $event->reason === 'Incomplete';
        });
    }
}
