<?php

namespace App\Jobs\Messaging;

use App\Models\SmsBatch;
use App\Models\SmsBatchRecipient;
use App\Support\Sms\Contracts\SmsClient;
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
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;

class SendSmsBatchJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public function __construct(private readonly int $smsBatchId) {}

    public function handle(): void
    {
        $batch = SmsBatch::query()
            ->with(['recipients' => function ($query): void {
                $query->whereIn('status', [
                    SmsBatchRecipient::STATUS_PENDING,
                    SmsBatchRecipient::STATUS_QUEUED,
                ])->orderBy('id');
            }])
            ->find($this->smsBatchId);

        if (! $batch || $batch->status === SmsBatch::STATUS_CANCELLED) {
            return;
        }

        if (! config('notifications.sms.enabled')) {
            $batch->forceFill([
                'status' => SmsBatch::STATUS_FAILED,
                'completed_at' => now(),
                'failed_count' => $batch->total_recipients,
            ])->save();

            SmsBatchRecipient::query()
                ->where('sms_batch_id', $batch->id)
                ->whereIn('status', [
                    SmsBatchRecipient::STATUS_PENDING,
                    SmsBatchRecipient::STATUS_QUEUED,
                ])
                ->update([
                    'status' => SmsBatchRecipient::STATUS_FAILED,
                    'error_message' => 'SMS channel disabled.',
                    'sent_at' => null,
                    'queued_at' => $batch->queued_at,
                ]);

            return;
        }

        if ($batch->status === SmsBatch::STATUS_QUEUED) {
            $batch->forceFill([
                'status' => SmsBatch::STATUS_PROCESSING,
                'dispatched_at' => now(),
            ])->save();
        }

        $client = app(SmsClient::class);
        $now = Carbon::now();

        /** @var Collection<int, SmsBatchRecipient> $recipients */
        $recipients = $batch->recipients;

        $terminalError = null;

        foreach ($recipients as $recipient) {
            $recipient->queued_at ??= $now;

            try {
                $client->send([$recipient->phone], $recipient->message_body, $recipient->idempotency_key);

                $recipient->forceFill([
                    'status' => SmsBatchRecipient::STATUS_SENT,
                    'sent_at' => Carbon::now(),
                    'error_message' => null,
                ])->save();
            } catch (InvalidCredentialsException|InsufficientFundsException|ScopeDeniedException|IpNotAllowedException $exception) {
                // Terminal, batch-wide failure (bad token, empty wallet, denied
                // scope/IP): every remaining recipient would fail identically.
                // Mark this one, flag the rest for a single bulk update, stop.
                $recipient->forceFill([
                    'status' => SmsBatchRecipient::STATUS_FAILED,
                    'sent_at' => null,
                    'error_message' => $exception->getMessage(),
                ])->save();

                $terminalError = $exception->getMessage();

                break;
            } catch (SmsClientException $exception) {
                // Per-recipient failure (e.g. 422 invalid_recipient): keep going.
                $recipient->forceFill([
                    'status' => SmsBatchRecipient::STATUS_FAILED,
                    'sent_at' => null,
                    'error_message' => $exception->getMessage(),
                ])->save();
            } catch (\Throwable $throwable) {
                Log::error('SMS batch recipient send failed', [
                    'batch_id' => $batch->id,
                    'recipient_id' => $recipient->id,
                    'exception' => $throwable,
                ]);

                $recipient->forceFill([
                    'status' => SmsBatchRecipient::STATUS_FAILED,
                    'sent_at' => null,
                    'error_message' => $throwable->getMessage(),
                ])->save();
            }
        }

        if ($terminalError !== null) {
            SmsBatchRecipient::query()
                ->where('sms_batch_id', $batch->id)
                ->whereIn('status', [
                    SmsBatchRecipient::STATUS_PENDING,
                    SmsBatchRecipient::STATUS_QUEUED,
                ])
                ->update([
                    'status' => SmsBatchRecipient::STATUS_FAILED,
                    'sent_at' => null,
                    'error_message' => $terminalError,
                ]);
        }

        $this->finalizeBatch($batch);
    }

    private function finalizeBatch(SmsBatch $batch): void
    {
        $counts = SmsBatchRecipient::query()
            ->selectRaw('status, COUNT(*) as aggregate')
            ->where('sms_batch_id', $batch->id)
            ->groupBy('status')
            ->pluck('aggregate', 'status');

        $sent = (int) ($counts[SmsBatchRecipient::STATUS_SENT] ?? 0);
        $failed = (int) ($counts[SmsBatchRecipient::STATUS_FAILED] ?? 0);
        $skipped = (int) ($counts[SmsBatchRecipient::STATUS_SKIPPED] ?? 0);
        $total = SmsBatchRecipient::query()
            ->where('sms_batch_id', $batch->id)
            ->count();

        $pending = (int) ($counts[SmsBatchRecipient::STATUS_PENDING] ?? 0);
        $queued = (int) ($counts[SmsBatchRecipient::STATUS_QUEUED] ?? 0);
        $hasFailures = $failed > 0;

        $batch->forceFill([
            'total_recipients' => $total,
            'sent_count' => $sent,
            'failed_count' => $failed,
            'skipped_count' => $skipped,
        ]);

        if ($pending === 0 && $queued === 0) {
            $batch->status = $hasFailures ? SmsBatch::STATUS_FAILED : SmsBatch::STATUS_COMPLETED;
            $batch->completed_at = now();
        }

        $batch->save();
    }
}
