<?php

namespace Tests\Unit\Jobs\Notifications;

use App\Jobs\Notifications\SendSmsNotificationJob;
use App\Models\Notification;
use App\Models\NotificationJob;
use App\Models\NotificationRecipient;
use App\Models\User;
use App\Services\Notifications\SmsNotifier;
use Mockery;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class SendSmsNotificationJobTest extends TestCase
{
    use RefreshDatabase;

    public function test_retry_skips_recipients_already_sent(): void
    {
        // Fix 7: on a hard-crash retry the job re-enters with the same recipient
        // set; recipients already delivered on a prior attempt must be skipped,
        // never messaged again.
        $sentUser = User::factory()->create(['is_member' => true]);
        $pendingUser = User::factory()->create(['is_member' => true]);
        $notification = Notification::factory()->create(['type' => 'membership_status']);

        // startOfSecond() matters: notification_recipients.delivered_at is a
        // plain MySQL `datetime` (no fractional seconds), so a now()-derived
        // value carrying microseconds is TRUNCATED on write and can never
        // equalTo() its own read-back — the assertion below would fail even
        // though the job never touched the row. Seeding a whole-second value
        // makes the round-trip exact, so the assertion still proves what it
        // claims: delivered_at was preserved byte-for-byte, not rewritten.
        $deliveredAt = now()->subHour()->startOfSecond();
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
            'channel' => 'sms',
            'status' => 'queued',
            'attempts' => 1,
            'environment' => 'production',
        ]);

        // Strict mock: send() must be called for the pending recipient ONLY.
        // A call carrying the already-sent user matches no expectation → fail.
        $smsNotifier = Mockery::mock(SmsNotifier::class);
        $smsNotifier->shouldReceive('send')
            ->once()
            ->with(
                Mockery::any(),
                Mockery::on(fn ($user) => $user->id === $pendingUser->id),
                Mockery::any(),
            )
            ->andReturn(['status' => 'ok']);

        (new SendSmsNotificationJob($job->id))->handle($smsNotifier);

        // Already-sent recipient untouched (no re-send, delivered_at preserved).
        $alreadySent->refresh();
        $this->assertSame(NotificationRecipient::STATUS_SENT, $alreadySent->status);
        $this->assertTrue($deliveredAt->equalTo($alreadySent->delivered_at));

        // The pending recipient was delivered on this attempt.
        $this->assertSame(NotificationRecipient::STATUS_SENT, $pending->fresh()->status);
    }
}
