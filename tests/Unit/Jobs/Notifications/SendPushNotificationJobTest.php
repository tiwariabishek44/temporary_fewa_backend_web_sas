<?php

namespace Tests\Unit\Jobs\Notifications;

use App\Jobs\Notifications\SendPushNotificationJob;
use App\Models\Notification;
use App\Models\NotificationJob;
use App\Models\NotificationRecipient;
use App\Models\User;
use App\Services\Notifications\PushNotifier;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class SendPushNotificationJobTest extends TestCase
{
    use RefreshDatabase;

    public function test_recipient_with_no_active_device_token_is_recorded_as_failed_not_succeeded(): void
    {
        $user = User::factory()->create(['is_member' => true]);
        $notification = Notification::factory()->create(['type' => 'membership_status']);

        $recipient = NotificationRecipient::query()->create([
            'notification_id' => $notification->id,
            'user_id' => $user->id,
            'status' => NotificationRecipient::STATUS_QUEUED,
            'queued_at' => now(),
        ]);

        $job = NotificationJob::query()->create([
            'notification_id' => $notification->id,
            'channel' => 'push',
            'status' => 'queued',
            'attempts' => 0,
            'environment' => 'production',
        ]);

        (new SendPushNotificationJob($job->id))->handle(app(PushNotifier::class));

        // The push had no reachable device, so it must surface as a failure
        // in the logs — never a silent success.
        $recipient->refresh();
        $job->refresh();

        $this->assertSame(NotificationRecipient::STATUS_FAILED, $recipient->status);
        $this->assertSame('No active device tokens at send time.', $recipient->error_message);
        $this->assertSame('failed', $job->status);

        $payload = $job->response_payload;
        $this->assertSame(0, $payload[0]['tokens']);
    }

    public function test_retry_skips_recipients_already_sent(): void
    {
        // Fix 7: on a hard-crash retry the job re-enters with the same recipient
        // set; recipients already delivered on a prior attempt must be skipped,
        // never pushed again.
        $sentUser = User::factory()->create(['is_member' => true]);
        $pendingUser = User::factory()->create(['is_member' => true]);
        $notification = Notification::factory()->create(['type' => 'membership_status']);

        $deliveredAt = now()->subHour();
        $alreadySent = NotificationRecipient::query()->create([
            'notification_id' => $notification->id,
            'user_id' => $sentUser->id,
            'status' => NotificationRecipient::STATUS_SENT,
            'delivered_at' => $deliveredAt,
        ]);

        $pending = NotificationRecipient::query()->create([
            'notification_id' => $notification->id,
            'user_id' => $pendingUser->id,
            'status' => NotificationRecipient::STATUS_QUEUED,
            'queued_at' => now(),
        ]);

        $job = NotificationJob::query()->create([
            'notification_id' => $notification->id,
            'channel' => 'push',
            'status' => 'queued',
            'attempts' => 1,
            'environment' => 'production',
        ]);

        // A strict mock: any attempt to push the already-sent user would call
        // tokensForUser($sentUser->id), for which no expectation exists → fail.
        $pushNotifier = \Mockery::mock(PushNotifier::class);
        $pushNotifier->shouldReceive('tokensForUser')
            ->once()
            ->with($pendingUser->id)
            ->andReturn(collect(['token-1']));
        $pushNotifier->shouldReceive('send')
            ->once()
            ->andReturn(['status' => 'ok']);

        (new SendPushNotificationJob($job->id))->handle($pushNotifier);

        // Already-sent recipient untouched (no re-push, delivered_at preserved).
        $alreadySent->refresh();
        $this->assertSame(NotificationRecipient::STATUS_SENT, $alreadySent->status);
        $this->assertTrue($deliveredAt->equalTo($alreadySent->delivered_at));

        // The pending recipient was delivered on this attempt.
        $this->assertSame(NotificationRecipient::STATUS_SENT, $pending->fresh()->status);
    }
}
