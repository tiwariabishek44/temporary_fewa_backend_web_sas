<?php

namespace Tests\Feature\Listeners;

use App\Events\MembershipActivated;
use App\Listeners\SendMembershipActivatedNotification;
use App\Models\AdminUser;
use App\Models\MembershipRequest;
use App\Models\MembershipType;
use App\Models\Notification;
use App\Services\Membership\MembershipOnboardingService;
use App\Services\Notifications\NotificationDispatcher;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class SendMembershipActivatedNotificationTest extends TestCase
{
    use RefreshDatabase;

    private function activateMembership(): array
    {
        $type = MembershipType::factory()->create([
            'code_numeric' => '77',
            'period_months' => 12,
            'default_renewal_charge' => 0,
        ]);

        $request = MembershipRequest::factory()->create([
            'membership_type_id' => $type->id,
            'status' => 'approved',
            'payment_status' => 'not_required',
        ]);

        $membership = app(MembershipOnboardingService::class)->handle(
            $request->fresh(),
            AdminUser::factory()->create()
        );

        return [$request->fresh(), $membership];
    }

    public function test_listener_creates_bilingual_in_app_notification_for_user(): void
    {
        [$request, $membership] = $this->activateMembership();

        Notification::query()->delete();

        app(SendMembershipActivatedNotification::class)
            ->handle(new MembershipActivated($membership, wasReactivated: false));

        $notification = Notification::query()->where('type', 'membership_activated')->first();

        $this->assertNotNull($notification, 'A membership_activated notification should be created.');
        $this->assertSame($request->user_id, $notification->user_id);
        $this->assertNotEmpty($notification->title_en);
        $this->assertNotEmpty($notification->title_ne);
        $this->assertNotEmpty($notification->body_en);
        $this->assertNotEmpty($notification->body_ne);
        $this->assertSame('/membership', $notification->link);

        $expectedMask = NotificationDispatcher::CHANNEL_IN_APP
            | NotificationDispatcher::CHANNEL_PUSH
            | NotificationDispatcher::CHANNEL_EMAIL;
        $this->assertSame($expectedMask, $notification->channel_mask);
    }

    public function test_listener_persists_recipient_for_in_app_inbox(): void
    {
        [$request, $membership] = $this->activateMembership();

        Notification::query()->delete();

        app(SendMembershipActivatedNotification::class)
            ->handle(new MembershipActivated($membership, wasReactivated: false));

        $notification = Notification::query()->where('type', 'membership_activated')->first();

        $this->assertNotNull($notification);
        $this->assertDatabaseHas('notification_recipients', [
            'notification_id' => $notification->id,
            'user_id' => $request->user_id,
        ]);
    }
}
