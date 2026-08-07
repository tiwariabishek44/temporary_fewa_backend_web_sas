<?php

namespace App\Jobs\Notifications;

use App\Models\NotificationJob;
use App\Models\NotificationRecipient;
use App\Services\Notifications\Exceptions\NotificationChannelException;
use App\Services\Notifications\SmsNotifier;
use App\Support\Sms\Exceptions\InsufficientFundsException;
use App\Support\Sms\Exceptions\InvalidCredentialsException;
use App\Support\Sms\Exceptions\IpNotAllowedException;
use App\Support\Sms\Exceptions\ScopeDeniedException;
use App\Support\Sms\Exceptions\SmsClientException;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Throwable;

class SendSmsNotificationJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public function __construct(private readonly int $notificationJobId) {}

    public function handle(SmsNotifier $smsNotifier): void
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
                'error_message' => 'Notification record not found for SMS job.',
            ])->save();

            return;
        }

        $results = [];
        $allSucceeded = true;
        $terminalError = null;

        // Skip recipients already delivered on a previous attempt: a hard crash
        // mid-loop leaves the job 'queued', so a retry re-enters here — without
        // this filter every already-sent recipient would be messaged again.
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
                $response = $smsNotifier->send($notification, $user, $recipient->idempotency_key);

                $recipient->forceFill([
                    'status' => NotificationRecipient::STATUS_SENT,
                    'delivered_at' => now(),
                    'error_message' => null,
                    'last_error_at' => null,
                ])->save();

                $results[] = [
                    'user_id' => $recipient->user_id,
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
            } catch (InvalidCredentialsException|InsufficientFundsException|ScopeDeniedException|IpNotAllowedException $exception) {
                // Terminal, batch-wide failure (bad token, empty wallet, denied
                // scope/IP): every remaining recipient would fail identically.
                // Mark this one, flag the rest for a single bulk update, stop.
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
                $terminalError = $exception->getMessage();

                break;
            } catch (SmsClientException $exception) {
                // Per-recipient provider failure (e.g. 422 invalid_recipient):
                // mark just this recipient and keep going so the rest are not
                // stranded when the job is retried.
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
                    'error_code' => 'SMS_EXCEPTION',
                    'error_message' => $exception->getMessage(),
                    'provider_response' => json_encode($results),
                    'response_payload' => $results,
                    'log_context' => $this->enrichLogContext($job, $results, 'failed', $timestamp),
                ])->save();

                throw $exception;
            }
        }

        if ($terminalError !== null) {
            $stranded = NotificationRecipient::query()
                ->where('notification_id', $notification->id)
                ->whereIn('status', [
                    NotificationRecipient::STATUS_PENDING,
                    NotificationRecipient::STATUS_QUEUED,
                ])
                ->update([
                    'status' => NotificationRecipient::STATUS_FAILED,
                    'error_message' => $terminalError,
                    'last_error_at' => now(),
                ]);

            if ($stranded > 0) {
                $results[] = [
                    'error' => $terminalError,
                    'stranded_marked_failed' => $stranded,
                ];
            }
        }

        $timestamp = now()->toIso8601String();

        $job->forceFill([
            'status' => $allSucceeded ? 'succeeded' : 'failed',
            'delivered_at' => $allSucceeded ? now() : null,
            'error_code' => $allSucceeded ? null : 'SMS_PARTIAL',
            'error_message' => $allSucceeded ? null : 'One or more SMS notifications failed.',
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
