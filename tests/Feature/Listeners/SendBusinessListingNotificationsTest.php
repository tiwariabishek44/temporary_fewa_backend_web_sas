<?php

namespace Tests\Feature\Listeners;

use App\Events\BusinessListingApproved;
use App\Events\BusinessListingRejected;
use App\Events\BusinessListingSubmitted;
use App\Listeners\SendBusinessListingApprovedNotification;
use App\Listeners\SendBusinessListingRejectedNotification;
use App\Listeners\SendBusinessListingSubmittedNotification;
use App\Models\BusinessListing;
use App\Models\District;
use App\Models\LocalLevel;
use App\Models\Notification;
use App\Models\Province;
use App\Models\User;
use App\Services\Notifications\NotificationDispatcher;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class SendBusinessListingNotificationsTest extends TestCase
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

    public function test_submitted_listener_creates_in_app_push_notification_for_owner(): void
    {
        $user = User::factory()->create();
        $listing = BusinessListing::factory()->create(['user_id' => $user->id]);

        app(SendBusinessListingSubmittedNotification::class)
            ->handle(new BusinessListingSubmitted($listing));

        $notification = Notification::query()->where('type', 'business_listing_submitted')->first();
        $this->assertNotNull($notification);
        $this->assertSame($user->id, $notification->user_id);
        $this->assertSame(
            NotificationDispatcher::CHANNEL_IN_APP | NotificationDispatcher::CHANNEL_PUSH,
            $notification->channel_mask,
        );
        $this->assertSame('/you/my-business-listing', $notification->link);
    }

    public function test_approved_listener_creates_notification_for_owner(): void
    {
        $user = User::factory()->create();
        $listing = BusinessListing::factory()->create(['user_id' => $user->id]);

        app(SendBusinessListingApprovedNotification::class)
            ->handle(new BusinessListingApproved($listing));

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
        $listing = BusinessListing::factory()->create(['user_id' => $user->id]);

        app(SendBusinessListingRejectedNotification::class)
            ->handle(new BusinessListingRejected($listing, 'Missing PAN document'));

        $notification = Notification::query()->where('type', 'business_listing_rejected')->first();
        $this->assertNotNull($notification);
        $this->assertSame($user->id, $notification->user_id);
        $this->assertStringContainsString('Missing PAN document', (string) $notification->body_en);
    }

    public function test_listeners_no_op_when_listing_has_no_owner(): void
    {
        // business_listings.user_id is NOT NULL at the DB level, so an
        // owner-less listing cannot be persisted. The listener's guard runs
        // before any DB read, so an unsaved model with a null user_id
        // exercises the intended no-op path.
        $listing = new BusinessListing([
            'business_name' => 'Orphan Listing',
            'user_id' => null,
        ]);

        app(SendBusinessListingSubmittedNotification::class)
            ->handle(new BusinessListingSubmitted($listing));

        $this->assertSame(0, Notification::query()->count());
    }
}
