<?php

namespace Tests\Feature\Listeners;

use App\Events\MembershipRequestStatusChanged;
use App\Listeners\SendMembershipStatusNotification;
use App\Models\MembershipRequest;
use App\Models\MembershipType;
use App\Models\Notification;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class SendMembershipStatusNotificationTest extends TestCase
{
    use RefreshDatabase;

    private function approvedRequest(string $paymentStatus): MembershipRequest
    {
        $type = MembershipType::factory()->create(['code_numeric' => '88']);

        return MembershipRequest::factory()->create([
            'membership_type_id' => $type->id,
            'status' => 'approved',
            'payment_status' => $paymentStatus,
        ]);
    }

    public function test_approved_with_pending_payment_keeps_proceed_with_payment_copy(): void
    {
        $request = $this->approvedRequest('pending');

        app(SendMembershipStatusNotification::class)->handle(
            new MembershipRequestStatusChanged($request, 'pending_review', 'approved')
        );

        $notification = Notification::query()->where('type', 'membership_status')->first();

        $this->assertNotNull($notification);
        $this->assertStringContainsString('proceed with payment', $notification->body_en);
        $this->assertStringContainsString('भुक्तानी', $notification->body_ne);
    }

    public function test_approved_with_paid_payment_drops_proceed_with_payment_copy(): void
    {
        $request = $this->approvedRequest('paid');

        app(SendMembershipStatusNotification::class)->handle(
            new MembershipRequestStatusChanged($request, 'pending_review', 'approved')
        );

        $notification = Notification::query()->where('type', 'membership_status')->first();

        $this->assertNotNull($notification);
        $this->assertStringNotContainsString('proceed with payment', $notification->body_en);
        $this->assertStringNotContainsString('भुक्तानी अगाडि', $notification->body_ne);
    }

    public function test_approved_with_no_payment_required_drops_proceed_with_payment_copy(): void
    {
        $request = $this->approvedRequest('not_required');

        app(SendMembershipStatusNotification::class)->handle(
            new MembershipRequestStatusChanged($request, 'pending_review', 'approved')
        );

        $notification = Notification::query()->where('type', 'membership_status')->first();

        $this->assertNotNull($notification);
        $this->assertStringNotContainsString('proceed with payment', $notification->body_en);
        $this->assertStringNotContainsString('भुक्तानी अगाडि', $notification->body_ne);
    }

    public function test_payload_data_carries_machine_readable_status_and_event(): void
    {
        // Bug report §4 — the mobile app can't tell approve vs reject from
        // the type field alone (both are 'membership_status'). The data
        // payload must carry a stable machine key so the app can branch
        // without parsing localized body text.
        $request = $this->approvedRequest('pending');
        $request->update(['status' => 'rejected']);

        app(SendMembershipStatusNotification::class)->handle(
            new MembershipRequestStatusChanged($request->fresh(), 'approved', 'rejected')
        );

        $notification = Notification::query()->where('type', 'membership_status')->first();

        $this->assertNotNull($notification);
        $this->assertIsArray($notification->data, 'data payload must be an array');
        $this->assertSame('rejected', $notification->data['status'] ?? null);
        $this->assertSame('membership_request_status', $notification->data['event'] ?? null);
    }

    public function test_payload_data_status_reflects_approved_transition(): void
    {
        $request = $this->approvedRequest('paid');

        app(SendMembershipStatusNotification::class)->handle(
            new MembershipRequestStatusChanged($request, 'pending_review', 'approved')
        );

        $notification = Notification::query()->where('type', 'membership_status')->first();

        $this->assertNotNull($notification);
        $this->assertSame('approved', $notification->data['status'] ?? null);
        $this->assertSame('membership_request_status', $notification->data['event'] ?? null);
    }

    // === C1: reviewer message + per-status copy + precise deep-link ===

    public function test_rejected_includes_review_notes_in_body_and_data(): void
    {
        $request = $this->approvedRequest('pending');
        $request->update(['status' => 'rejected', 'review_notes' => 'Missing PAN']);

        app(SendMembershipStatusNotification::class)->handle(
            new MembershipRequestStatusChanged($request->fresh(), 'pending_review', 'rejected')
        );

        $notification = Notification::query()->where('type', 'membership_status')->first();

        $this->assertNotNull($notification);
        $this->assertStringContainsString('Missing PAN', $notification->body_en);
        $this->assertSame('Missing PAN', $notification->data['review_notes'] ?? null);
        $this->assertSame('/membership', $notification->link);
    }

    public function test_rejected_without_notes_falls_back_to_generic_copy(): void
    {
        $request = $this->approvedRequest('pending');
        $request->update(['status' => 'rejected', 'review_notes' => null]);

        app(SendMembershipStatusNotification::class)->handle(
            new MembershipRequestStatusChanged($request->fresh(), 'pending_review', 'rejected')
        );

        $notification = Notification::query()->where('type', 'membership_status')->first();

        $this->assertNotNull($notification);
        $this->assertStringContainsString('not approved', $notification->body_en);
        $this->assertArrayHasKey('review_notes', $notification->data);
        $this->assertNull($notification->data['review_notes']);
    }

    public function test_needs_more_info_includes_reason_and_title(): void
    {
        $type = MembershipType::factory()->create(['code_numeric' => '77']);
        $request = MembershipRequest::factory()->create([
            'membership_type_id' => $type->id,
            'status' => 'needs_more_info',
            'payment_status' => 'pending',
            'needs_more_info_reason' => 'Re-upload photo',
        ]);

        app(SendMembershipStatusNotification::class)->handle(
            new MembershipRequestStatusChanged($request, 'pending_review', 'needs_more_info')
        );

        $notification = Notification::query()->where('type', 'membership_status')->first();

        $this->assertNotNull($notification);
        $this->assertStringContainsString('Re-upload photo', $notification->body_en);
        $this->assertStringContainsString('information', strtolower($notification->title_en));
        $this->assertSame('Re-upload photo', $notification->data['needs_more_info_reason'] ?? null);
        $this->assertSame('needs_more_info', $notification->data['status'] ?? null);
        $this->assertSame('/membership', $notification->link);
    }

    public function test_awaiting_payment_invites_payment_with_pay_link(): void
    {
        $type = MembershipType::factory()->create(['code_numeric' => '66']);
        $request = MembershipRequest::factory()->create([
            'membership_type_id' => $type->id,
            'status' => 'awaiting_payment',
            'payment_status' => 'pending',
        ]);

        app(SendMembershipStatusNotification::class)->handle(
            new MembershipRequestStatusChanged($request, 'pending_review', 'awaiting_payment')
        );

        $notification = Notification::query()->where('type', 'membership_status')->first();

        $this->assertNotNull($notification);
        $this->assertSame('awaiting_payment', $notification->data['status'] ?? null);
        $this->assertStringContainsString('pay', strtolower($notification->body_en));
        // Pay-bound status -> applicant pay deep-link, not the generic /membership.
        $this->assertSame('/membership/application/invoice', $notification->link);
    }

    public function test_approved_awaiting_payment_uses_pay_link(): void
    {
        $request = $this->approvedRequest('pending'); // approved + unpaid balance

        app(SendMembershipStatusNotification::class)->handle(
            new MembershipRequestStatusChanged($request, 'pending_review', 'approved')
        );

        $notification = Notification::query()->where('type', 'membership_status')->first();

        $this->assertNotNull($notification);
        $this->assertSame('/membership/application/invoice', $notification->link);
    }

    public function test_approved_paid_uses_membership_link_and_neutral_copy(): void
    {
        $request = $this->approvedRequest('paid');

        app(SendMembershipStatusNotification::class)->handle(
            new MembershipRequestStatusChanged($request, 'pending_review', 'approved')
        );

        $notification = Notification::query()->where('type', 'membership_status')->first();

        $this->assertNotNull($notification);
        $this->assertSame('/membership', $notification->link);
        $this->assertStringNotContainsString('proceed with payment', $notification->body_en);
    }

    public function test_data_always_carries_review_keys_even_when_null(): void
    {
        $request = $this->approvedRequest('paid');

        app(SendMembershipStatusNotification::class)->handle(
            new MembershipRequestStatusChanged($request, 'pending_review', 'approved')
        );

        $notification = Notification::query()->where('type', 'membership_status')->first();

        $this->assertNotNull($notification);
        $this->assertArrayHasKey('review_notes', $notification->data);
        $this->assertArrayHasKey('needs_more_info_reason', $notification->data);
    }
}
