<?php

namespace Tests\Feature\Listeners;

use App\Events\NcdaBusinessListingApproved;
use App\Events\NcdaBusinessListingRejected;
use App\Events\NcdaBusinessListingSubmitted;
use App\Listeners\SendNcdaBusinessListingApprovedNotification;
use App\Listeners\SendNcdaBusinessListingRejectedNotification;
use App\Listeners\SendNcdaBusinessListingSubmittedNotification;
use App\Models\District;
use App\Models\LocalLevel;
use App\Models\NcdaBusinessListing;
use App\Models\Notification;
use App\Models\Province;
use App\Models\User;
use App\Services\Notifications\NotificationDispatcher;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class SendNcdaBusinessListingNotificationsTest extends TestCase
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

        // Other fork tests create notifications inside $tenant->run(), whose
        // writes escape RefreshDatabase's transaction and persist in the tenant
        // DB. Clear the table so this test's count/first() assertions are not
        // polluted by leaked rows from earlier tests.
        Notification::query()->delete();
    }

    public function test_submitted_listener_creates_in_app_push_notification_for_owner(): void
    {
        $user = User::factory()->create();
        $listing = NcdaBusinessListing::factory()->create(['user_id' => $user->id]);

        app(SendNcdaBusinessListingSubmittedNotification::class)
            ->handle(new NcdaBusinessListingSubmitted($listing));

        $notification = Notification::query()
            ->where('type', 'business_listing_submitted')
            ->where('user_id', $user->id)
            ->first();
        $this->assertNotNull($notification);
        $this->assertSame($user->id, $notification->user_id);
        $this->assertSame(
            NotificationDispatcher::CHANNEL_IN_APP | NotificationDispatcher::CHANNEL_PUSH,
            $notification->channel_mask,
        );
        $this->assertSame('/you/my-directory-listing', $notification->link);
    }

    public function test_approved_listener_creates_notification_for_owner(): void
    {
        $user = User::factory()->create();
        $listing = NcdaBusinessListing::factory()->create(['user_id' => $user->id]);

        app(SendNcdaBusinessListingApprovedNotification::class)
            ->handle(new NcdaBusinessListingApproved($listing));

        $notification = Notification::query()->where('type', 'business_listing_approved')->first();
        $this->assertNotNull($notification);
        $this->assertSame($user->id, $notification->user_id);
        $this->assertSame(
            NotificationDispatcher::CHANNEL_IN_APP | NotificationDispatcher::CHANNEL_PUSH,
            $notification->channel_mask,
        );
    }

    public function test_rejected_listener_includes_reason_in_body(): void
    {
        $user = User::factory()->create();
        $listing = NcdaBusinessListing::factory()->create(['user_id' => $user->id]);

        app(SendNcdaBusinessListingRejectedNotification::class)
            ->handle(new NcdaBusinessListingRejected($listing, 'Missing PAN document'));

        $notification = Notification::query()->where('type', 'business_listing_rejected')->first();
        $this->assertNotNull($notification);
        $this->assertSame($user->id, $notification->user_id);
        $this->assertStringContainsString('Missing PAN document', (string) $notification->body_en);
    }

    public function test_listeners_no_op_when_listing_has_no_owner(): void
    {
        // ncda_business_listings.user_id is NOT NULL at the DB level, so an
        // owner-less listing cannot be persisted. The listener's guard runs
        // before any DB read, so an unsaved model with a null user_id
        // exercises the intended no-op path.
        $listing = new NcdaBusinessListing([
            'business_name' => 'Orphan Listing',
            'user_id' => null,
        ]);

        app(SendNcdaBusinessListingSubmittedNotification::class)
            ->handle(new NcdaBusinessListingSubmitted($listing));

        $this->assertSame(0, Notification::query()->count());
    }
}
