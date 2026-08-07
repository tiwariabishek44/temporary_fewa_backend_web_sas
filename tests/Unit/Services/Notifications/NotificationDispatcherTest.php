<?php

namespace Tests\Unit\Services\Notifications;

use App\Jobs\Notifications\SendEmailNotificationJob;
use App\Jobs\Notifications\SendPushNotificationJob;
use App\Jobs\Notifications\SendSmsNotificationJob;
use App\Models\Member;
use App\Models\Membership;
use App\Models\MembershipType;
use App\Models\Notification;
use App\Models\NotificationJob;
use App\Models\NotificationRecipient;
use App\Models\User;
use App\Services\Notifications\NotificationDispatcher;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Tests\TestCase;

class NotificationDispatcherTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_dispatches_channels_and_recipients_for_direct_user(): void
    {
        Bus::fake();

        config()->set('notifications.sms.enabled', true);
        config()->set('notifications.email.enabled', true);

        $user = User::factory()->create();

        /** @var NotificationDispatcher $dispatcher */
        $dispatcher = app(NotificationDispatcher::class);

        $notification = $dispatcher->dispatch([
            'user_id' => $user->id,
            'type' => 'test_event',
            'title_en' => 'Test Title',
            'body_en' => 'Body',
            'channel_mask' => NotificationDispatcher::CHANNEL_IN_APP
                | NotificationDispatcher::CHANNEL_PUSH
                | NotificationDispatcher::CHANNEL_SMS
                | NotificationDispatcher::CHANNEL_EMAIL,
        ]);

        $this->assertInstanceOf(Notification::class, $notification);
        $this->assertDatabaseHas('notification_recipients', [
            'notification_id' => $notification->id,
            'user_id' => $user->id,
        ]);

        $this->assertEquals(3, NotificationJob::query()->where('notification_id', $notification->id)->count());

        Bus::assertDispatched(SendPushNotificationJob::class);
        Bus::assertDispatched(SendSmsNotificationJob::class);
        Bus::assertDispatched(SendEmailNotificationJob::class);
    }

    /**
     * @return array<string,array{0:string}>
     */
    public static function memberOnlyTypeProvider(): array
    {
        return [
            'notice' => ['notice_published'],
            'news' => ['news'],
            'loan prefix' => ['loan_payment_received'],
            'loan reminder prefix' => ['loan_installment_overdue'],
            'support prefix' => ['support_ticket_reply'],
            'chat' => ['chat_message'],
        ];
    }

    /**
     * @dataProvider memberOnlyTypeProvider
     */
    public function test_non_member_does_not_receive_member_only_single_user_notification(string $type): void
    {
        Bus::fake();

        $nonMember = User::factory()->create(['is_member' => false]);

        /** @var NotificationDispatcher $dispatcher */
        $dispatcher = app(NotificationDispatcher::class);

        $notification = $dispatcher->dispatch([
            'user_id' => $nonMember->id,
            'type' => $type,
            'title_en' => 'Member-only message',
            'body_en' => 'Content for members.',
            'channel_mask' => NotificationDispatcher::CHANNEL_IN_APP
                | NotificationDispatcher::CHANNEL_PUSH,
        ]);

        // Nothing is persisted or delivered: no notification row, no in-app
        // inbox row, no push job.
        $this->assertNull($notification->id);
        $this->assertDatabaseMissing('notifications', [
            'user_id' => $nonMember->id,
            'type' => $type,
        ]);
        $this->assertDatabaseMissing('notification_recipients', [
            'user_id' => $nonMember->id,
        ]);
        Bus::assertNotDispatched(SendPushNotificationJob::class);
    }

    public function test_non_member_receives_unrestricted_and_lifecycle_notifications(): void
    {
        Bus::fake();

        $nonMember = User::factory()->create(['is_member' => false]);

        /** @var NotificationDispatcher $dispatcher */
        $dispatcher = app(NotificationDispatcher::class);

        // Membership lifecycle + registered-user features (business listings,
        // training, professional approval) all reach a non-member.
        foreach ([
            'membership_status',
            'membership_activated',
            'business_listing_submitted',
            'training_enrolled',
        ] as $type) {
            $notification = $dispatcher->dispatch([
                'user_id' => $nonMember->id,
                'type' => $type,
                'title_en' => 'Membership update',
                'body_en' => 'Your membership status changed.',
                'channel_mask' => NotificationDispatcher::CHANNEL_IN_APP
                    | NotificationDispatcher::CHANNEL_PUSH,
            ]);

            $this->assertNotNull($notification->id);
            $this->assertDatabaseHas('notification_recipients', [
                'notification_id' => $notification->id,
                'user_id' => $nonMember->id,
            ]);
        }

        Bus::assertDispatched(SendPushNotificationJob::class);
    }

    public function test_target_user_ids_excludes_non_members_for_non_exempt_type(): void
    {
        Bus::fake();

        $member = User::factory()->create(['is_member' => true]);
        $nonMember = User::factory()->create(['is_member' => false]);

        /** @var NotificationDispatcher $dispatcher */
        $dispatcher = app(NotificationDispatcher::class);

        $notification = $dispatcher->dispatch([
            'type' => 'loan_created',
            'title_en' => 'Loan created',
            'body_en' => 'A loan was created.',
            'channel_mask' => NotificationDispatcher::CHANNEL_IN_APP,
            'target_user_ids' => [$member->id, $nonMember->id],
        ]);

        $recipientIds = NotificationRecipient::query()
            ->where('notification_id', $notification->id)
            ->pluck('user_id')
            ->all();

        $this->assertContains($member->id, $recipientIds);
        $this->assertNotContains($nonMember->id, $recipientIds);
    }

    public function test_audience_filters_resolve_broadcast_recipients(): void
    {
        Bus::fake();

        $activeUser = User::factory()->create([
            'is_member' => true,
        ]);
        $inactiveUser = User::factory()->create([
            'is_active' => false,
        ]);

        $membershipType = MembershipType::factory()->create();

        $activeUser->member()->create([
            'membership_type_id' => $membershipType->id,
            'member_code' => 'ACME-001',
            'is_active' => true,
        ]);

        /** @var NotificationDispatcher $dispatcher */
        $dispatcher = app(NotificationDispatcher::class);

        $notification = $dispatcher->dispatch([
            'type' => 'broadcast',
            'title_en' => 'Broadcast',
            'body_en' => 'Message',
            'channel_mask' => NotificationDispatcher::CHANNEL_IN_APP,
            'broadcast' => true,
        ]);

        $recipientIds = NotificationRecipient::query()
            ->where('notification_id', $notification->id)
            ->pluck('user_id')
            ->all();

        $this->assertContains($activeUser->id, $recipientIds);
        $this->assertNotContains($inactiveUser->id, $recipientIds);
    }

    public function test_broadcast_excludes_non_members_even_with_a_member_row(): void
    {
        Bus::fake();

        $membershipType = MembershipType::factory()->create();

        // Active member — should receive the broadcast.
        $member = User::factory()->create(['is_member' => true]);
        $member->member()->create([
            'membership_type_id' => $membershipType->id,
            'member_code' => 'ACME-100',
            'is_active' => true,
        ]);

        // Lapsed/deprovisioned user: `is_member` is false but the `member` row
        // lingers (deprovisioning only flips `member.is_active` off). This is
        // the regression — a bare whereHas('member') would leak them in.
        $lapsed = User::factory()->create(['is_member' => false]);
        $lapsed->member()->create([
            'membership_type_id' => $membershipType->id,
            'member_code' => 'ACME-101',
            'is_active' => false,
        ]);

        // Brand-new registrant: not a member, no member row.
        $registrant = User::factory()->create(['is_member' => false]);

        /** @var NotificationDispatcher $dispatcher */
        $dispatcher = app(NotificationDispatcher::class);

        $notification = $dispatcher->dispatch([
            'type' => 'notice_published',
            'title_en' => 'New Notice',
            'body_en' => 'A new notice has been published.',
            'channel_mask' => NotificationDispatcher::CHANNEL_IN_APP,
            'broadcast' => true,
        ]);

        $recipientIds = NotificationRecipient::query()
            ->where('notification_id', $notification->id)
            ->pluck('user_id')
            ->all();

        $this->assertContains($member->id, $recipientIds);
        $this->assertNotContains($lapsed->id, $recipientIds);
        $this->assertNotContains($registrant->id, $recipientIds);
    }

    public function test_extended_audience_filters_limit_recipients(): void
    {
        Bus::fake();

        $membershipType = MembershipType::factory()->create([
            'default_renewal_charge' => 5000,
            'period_months' => 12,
        ]);

        $targetUser = User::factory()->create([
            'preferred_locale' => 'en',
            'is_member' => true,
            'is_active' => true,
        ]);

        $targetMember = Member::factory()
            ->for($targetUser)
            ->state([
                'membership_type_id' => $membershipType->id,
                'account_source' => 'admin_manual',
                'is_active' => true,
                'is_lifetime' => false,
            ])
            ->create();

        Membership::factory()
            ->for($targetMember)
            ->state([
                'membership_type_id' => $membershipType->id,
                'status' => 'active',
                'term_start' => now()->subMonth(),
                'term_end' => now()->addDays(5),
            ])
            ->create();

        $otherUser = User::factory()->create([
            'preferred_locale' => 'ne',
            'is_member' => true,
            'is_active' => true,
        ]);

        $otherMember = Member::factory()
            ->for($otherUser)
            ->state([
                'membership_type_id' => $membershipType->id,
                'account_source' => 'self_service',
                'is_active' => true,
                'is_lifetime' => false,
            ])
            ->create();

        Membership::factory()
            ->for($otherMember)
            ->state([
                'membership_type_id' => $membershipType->id,
                'status' => 'active',
                'term_start' => now()->subMonths(2),
                'term_end' => now()->addDays(45),
            ])
            ->create();

        /** @var NotificationDispatcher $dispatcher */
        $dispatcher = app(NotificationDispatcher::class);

        $notification = $dispatcher->dispatch([
            'type' => 'extended_filters',
            'title_en' => 'Extended Filters',
            'body_en' => 'Body',
            'channel_mask' => NotificationDispatcher::CHANNEL_IN_APP,
            'broadcast' => false,
            'audience_filters' => [
                'membership_status' => ['active'],
                'membership_type_ids' => [$membershipType->id],
                'account_source' => ['admin_manual'],
                'preferred_locales' => ['en'],
                'member_is_active' => true,
                'member_is_lifetime' => false,
                'expiring_within_days' => 14,
            ],
        ]);

        $recipientIds = NotificationRecipient::query()
            ->where('notification_id', $notification->id)
            ->pluck('user_id');

        $this->assertEquals(1, $recipientIds->count());
        $this->assertTrue($recipientIds->contains($targetUser->id));
        $this->assertFalse($recipientIds->contains($otherUser->id));
    }
}
