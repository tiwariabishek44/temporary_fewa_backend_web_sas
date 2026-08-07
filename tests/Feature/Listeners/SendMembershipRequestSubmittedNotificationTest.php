<?php

namespace Tests\Feature\Listeners;

use App\Events\MembershipRequestSubmitted;
use App\Listeners\SendMembershipRequestSubmittedNotification;
use App\Models\MembershipRequest;
use App\Models\MembershipType;
use App\Models\Notification;
use App\Models\User;
use App\Services\Notifications\NotificationDispatcher;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * The registration-complete acknowledgement. When a membership request is
 * submitted (web wizard OR mobile/API), the applicant receives an
 * "Application received" notification (in-app + push) with a link to their
 * status page. Mirrors the business-listing submitted listener contract.
 */
class SendMembershipRequestSubmittedNotificationTest extends TestCase
{
    use RefreshDatabase;

    private function makeRequest(User $user): MembershipRequest
    {
        $type = MembershipType::factory()->create(['is_active' => true]);

        return MembershipRequest::query()->create([
            'user_id' => $user->id,
            'membership_type_id' => $type->id,
            'name' => $user->name,
            'email' => $user->email,
            'phone' => '9800000000',
            'status' => 'pending_review',
            'payment_status' => 'not_required',
            'submitted_at' => now(),
            'status_changed_at' => now(),
            'submitted_via' => 'self_service',
        ]);
    }

    public function test_listener_creates_in_app_push_notification_for_applicant(): void
    {
        $user = User::factory()->create(['is_member' => false]);
        $request = $this->makeRequest($user);

        app(SendMembershipRequestSubmittedNotification::class)
            ->handle(new MembershipRequestSubmitted($request));

        $notification = Notification::query()
            ->where('type', 'membership_request_submitted')
            ->first();

        $this->assertNotNull($notification);
        $this->assertSame($user->id, $notification->user_id);
        $this->assertSame(
            NotificationDispatcher::CHANNEL_IN_APP | NotificationDispatcher::CHANNEL_PUSH,
            $notification->channel_mask,
        );
        $this->assertNotEmpty($notification->title_en);
        $this->assertNotEmpty($notification->title_ne);
        $this->assertNotEmpty($notification->body_en);
        $this->assertNotEmpty($notification->body_ne);
        $this->assertSame('/dashboard/profile', $notification->link);

        // The applicant (a non-member) must actually receive the in-app row —
        // membership_request_submitted is NOT a member-only category, so it
        // passes the dispatcher's membership gate.
        $this->assertSame(1, $notification->recipients()->where('user_id', $user->id)->count());
    }

    public function test_listener_no_ops_when_request_has_no_user(): void
    {
        $type = MembershipType::factory()->create(['is_active' => true]);

        $request = new MembershipRequest([
            'membership_type_id' => $type->id,
            'user_id' => null,
            'status' => 'pending_review',
        ]);

        app(SendMembershipRequestSubmittedNotification::class)
            ->handle(new MembershipRequestSubmitted($request));

        $this->assertSame(0, Notification::query()->count());
    }
}
