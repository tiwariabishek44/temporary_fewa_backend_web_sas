<?php

namespace App\Jobs\Notifications;

use App\Models\NotificationJob;
use App\Models\NotificationRecipient;
use App\Services\Notifications\EmailNotifier;
use App\Services\Notifications\Exceptions\NotificationChannelException;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Throwable;

class SendEmailNotificationJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public function __construct(private readonly int $notificationJobId) {}

    public function handle(EmailNotifier $emailNotifier): void
    {
        $job = NotificationJob::query()
            ->with(['notification.recipients.user'])
            ->find($this->notificationJobId);

        if (! $job || $job->status !== 'queued') {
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
                'error_message' => 'Notification record not found for email job.',
            ])->save();

            return;
        }

        $results = [];
        $allSucceeded = true;

        foreach ($notification->recipients as $recipient) {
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
                $emailNotifier->send($notification, $user);

                $recipient->forceFill([
                    'status' => NotificationRecipient::STATUS_SENT,
                    'delivered_at' => now(),
                    'error_message' => null,
                    'last_error_at' => null,
                ])->save();

                $results[] = [
                    'user_id' => $recipient->user_id,
                    'queued' => true,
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
                    'error_code' => 'EMAIL_EXCEPTION',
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
            'error_code' => $allSucceeded ? null : 'EMAIL_PARTIAL',
            'error_message' => $allSucceeded ? null : 'One or more email notifications failed.',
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
