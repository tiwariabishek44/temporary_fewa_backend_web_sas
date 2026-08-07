<?php

namespace App\Jobs\Notifications;

use App\Models\NotificationJob;
use App\Models\NotificationRecipient;
use App\Services\Notifications\Exceptions\NotificationChannelException;
use App\Services\Notifications\PushNotifier;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Throwable;

class SendPushNotificationJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public function __construct(private readonly int $notificationJobId) {}

    public function handle(PushNotifier $pushNotifier): void
    {
        $job = NotificationJob::query()
            ->with(['notification.recipients.user'])
            ->find($this->notificationJobId);

        if (! $job) {
            return;
        }

        if ($job->status !== 'queued') {
            return;
        }

        $job->increment('attempts');
        $job->forceFill([
            'last_attempt_at' => now(),
        ])->save();

        $notification = $job->notification;

        if (! $notification) {
            $job->forceFill([
                'status' => 'failed',
                'error_code' => 'NOTIFICATION_MISSING',
                'error_message' => 'Notification record not found for push job.',
            ])->save();

            return;
        }

        $results = [];
        $allSucceeded = true;

        // Skip recipients already delivered on a previous attempt: a hard crash
        // mid-loop leaves the job 'queued', so a retry re-enters here — without
        // this filter every already-sent recipient would be pushed again.
        $recipients = $notification->recipients->reject(
            fn (NotificationRecipient $recipient) => $recipient->status === NotificationRecipient::STATUS_SENT
        );

        foreach ($recipients as $recipient) {
            $user = $recipient->user;

            if (! $user) {
                $recipient->forceFill([
                    'status' => NotificationRecipient::STATUS_FAILED,
                    'error_message' => 'Recipient user missing.',
                    'last_error_at' => now(),
                ])->save();

                $results[] = [
                    'user_id' => $recipient->user_id,
                    'error' => 'Recipient user missing.',
                ];
                $allSucceeded = false;

                continue;
            }

            try {
                $tokens = $pushNotifier->tokensForUser($recipient->user_id);

                // A recipient with no active device token gets nothing pushed.
                // Record it as a failed delivery (not a silent success) so the
                // send logs surface exactly which users — e.g. a freshly
                // approved member — had no reachable device at send time.
                if ($tokens->isEmpty()) {
                    $recipient->forceFill([
                        'status' => NotificationRecipient::STATUS_FAILED,
                        'error_message' => 'No active device tokens at send time.',
                        'last_error_at' => now(),
                    ])->save();

                    $results[] = [
                        'user_id' => $recipient->user_id,
                        'tokens' => 0,
                        'error' => 'No active device tokens at send time.',
                    ];

                    $allSucceeded = false;

                    continue;
                }

                $response = $pushNotifier->send($notification, $user, $tokens);

                $recipient->forceFill([
                    'status' => NotificationRecipient::STATUS_SENT,
                    'delivered_at' => now(),
                    'error_message' => null,
                    'last_error_at' => null,
                ])->save();

                $results[] = [
                    'user_id' => $recipient->user_id,
                    'tokens' => $tokens->count(),
                    'response' => $response,
                ];
            } catch (NotificationChannelException $exception) {
                $recipient->forceFill([
                    'status' => NotificationRecipient::STATUS_FAILED,
                    'error_message' => $exception->getMessage(),
                    'last_error_at' => now(),
                ])->save();

                $results[] = [
                    'user_id' => $recipient->user_id,
                    'error' => $exception->getMessage(),
                ];

                $allSucceeded = false;
            } catch (Throwable $exception) {
                $recipient->forceFill([
                    'status' => NotificationRecipient::STATUS_FAILED,
                    'error_message' => $exception->getMessage(),
                    'last_error_at' => now(),
                ])->save();

                $timestamp = now()->toIso8601String();

                $job->forceFill([
                    'status' => 'failed',
                    'error_code' => 'PUSH_EXCEPTION',
                    'error_message' => $exception->getMessage(),
                    'provider_response' => json_encode($results),
                    'response_payload' => $results,
                    'log_context' => $this->enrichLogContext($job, $results, 'failed', $timestamp),
                ])->save();

                throw $exception;
            }
        }

        $timestamp = now()->toIso8601String();

        $job->forceFill([
            'status' => $allSucceeded ? 'succeeded' : 'failed',
            'delivered_at' => $allSucceeded ? now() : null,
            'error_code' => $allSucceeded ? null : 'PUSH_PARTIAL',
            'error_message' => $allSucceeded ? null : 'One or more push notifications failed.',
            'provider_response' => json_encode($results),
            'response_payload' => $results,
            'log_context' => $this->enrichLogContext($job, $results, $allSucceeded ? 'succeeded' : 'partial', $timestamp),
        ])->save();
    }

    /**
     * @param  array<int,array<string,mixed>>  $entries
     */
    private function enrichLogContext(NotificationJob $job, array $entries, string $status, string $timestamp): array
    {
        $context = $job->log_context ?? [];
        $attemptLog = $context['attempts_log'] ?? [];
        $attemptLog[] = [
            'attempt' => $job->attempts,
            'status' => $status,
            'timestamp' => $timestamp,
            'entries' => $entries,
        ];

        $context['attempts'] = $job->attempts;
        $context['attempts_log'] = $attemptLog;

        return $context;
    }
}
