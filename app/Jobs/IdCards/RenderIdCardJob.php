<?php

namespace App\Jobs\IdCards;

use App\Models\IdCardIssue;
use App\Services\IdCards\IssueService;
use App\Services\IdCards\Renderer;
use App\Support\Renderers\CacheHasher;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Throwable;

class RenderIdCardJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /**
     * RETRY BUDGET — READ BEFORE CHANGING EITHER END.
     *
     * PRECEDENCE (verified against this app's vendored Laravel, not folklore):
     * `Illuminate\Queue\Queue::createObjectPayload()` serialises this property into
     * the job payload as `maxTries` (`'maxTries' => $this->getJobTries($job)`), and
     * `Worker::markJobAsFailedIfWillExceedMaxAttempts()` /
     * `markJobAsFailedIfAlreadyExceedsMaxAttempts()` both do
     * `$maxTries = ! is_null($job->maxTries()) ? $job->maxTries() : $maxTries;`
     * where `Job::maxTries()` is `$this->payload()['maxTries'] ?? null` and the
     * second `$maxTries` is the CLI `--tries` flag. So THE JOB'S $tries WINS; the
     * worker flag is only a fallback for jobs that declare none.
     * ⇒ `--tries=1` on the `renders` worker (docker/php/supervisord.conf) does NOT
     * cap this job at one attempt, and this value is the one to tune. Do not
     * "fix" the supervisord flag instead — it would change nothing here and would
     * silently re-cap every other job on that queue.
     *
     * BUDGET: 5 attempts must cover BOTH
     *  - a WithoutOverlapping release (a concurrent render of the SAME issue
     *    releases the job back with ->releaseAfter(); a release still consumes an
     *    attempt), and
     *  - a transient Imagick/IO failure (which has its own backoff below).
     * A bulk regenerate of N rows that collapse to one issue is the common case for
     * the former; 3 attempts (the old value) could be burned by releases alone.
     */
    public int $tries = 5;

    // T7-005: must be strictly < queue retry_after (default 90) to avoid double execution.
    public int $timeout = 60;

    public function __construct(public readonly int $issueId)
    {
        $this->onQueue('renders');
    }

    /**
     * NO TWO WORKERS MAY RENDER THE SAME ISSUE AT ONCE.
     *
     * Row-reuse means a regenerate keeps the issue's id AND serial, so every render
     * of an issue writes the SAME storage paths and swaps the SAME File rows. With
     * `numprocs = 2` on the `renders` queue, two workers running finalize() on one
     * issue would race: worker B deletes the blob + File row that worker A just
     * wrote, the FK (nullOnDelete) nulls A's file_id, and the member is left stuck
     * on "preparing" or staring at a broken image. Bulk regenerate is the trigger —
     * N selected rows of one member now collapse to ONE issue id, and each call
     * dispatches its own job.
     *
     * The key is TENANT-SCOPED on purpose: CacheTenancyBootstrapper is disabled
     * (config/tenancy.php), so the lock store is SHARED across tenants and a bare
     * issue id would let tenant A's render block tenant B's unrelated card.
     * Tenancy is already initialized here — stancl's QueueTenancyBootstrapper runs
     * on the JobProcessing event, which fires before job middleware.
     *
     * releaseAfter(15): a blocked job goes back to the queue and retries in 15s
     * (consuming one of the 5 attempts above) rather than being dropped.
     * expireAfter(120): > $timeout (60s), so a worker killed mid-render cannot wedge
     * the issue behind a lock that nobody will ever release.
     *
     * @return array<int, object>
     */
    public function middleware(): array
    {
        return [
            (new WithoutOverlapping($this->lockKey()))
                ->releaseAfter(15)
                ->expireAfter(120),
        ];
    }

    public function lockKey(): string
    {
        $tenantKey = tenancy()->initialized ? (string) tenant()->getTenantKey() : 'central';

        return 'idcard-render:'.$tenantKey.':'.$this->issueId;
    }

    /**
     * @return array<int, int>
     */
    public function backoff(): array
    {
        return [10, 30, 60, 60];
    }

    public function handle(Renderer $renderer, IssueService $issues): void
    {
        $issue = IdCardIssue::with('template')->findOrFail($this->issueId);

        $issue->forceFill(['render_status' => 'rendering'])->save();

        try {
            $binaries = $renderer->render($issue->template, $issue, $issue->payload_json ?? []);
            $issues->finalize($issue, $binaries['front'], $binaries['back'] ?? null);

            $cacheHash = CacheHasher::hash(
                templateId: $issue->template_id,
                templateUpdatedAt: (string) $issue->template->updated_at,
                payload: $issue->payload_json ?? [],
            );

            $issue->forceFill([
                'render_status' => 'ready',
                'cache_hash' => $cacheHash,
            ])->save();
        } catch (Throwable $e) {
            // DELIBERATELY NON-DESTRUCTIVE: record the failure and nothing else.
            // Since a regenerate refreshes the recipient's existing row, this row
            // still carries their PREVIOUS, valid card (file_id/back_file_id +
            // status=generated). Never null those here — a failed re-render must
            // leave the member holding the card they already have. (This is why
            // IssueService::markRenderFailed(), which nulled them, was deleted.)
            $issue->forceFill([
                'render_status' => 'failed',
                'failure_reason' => mb_substr($e->getMessage(), 0, 65535),
            ])->save();

            // Rethrow so the queue marks the job as failed and triggers failed()
            // + retries ($tries = 5, backoff [10,30,60,60]).
            throw $e;
        }
    }

    public function failed(Throwable $e): void
    {
        Log::error('RenderIdCardJob failed', [
            'issue_id' => $this->issueId,
            'exception' => $e->getMessage(),
            'trace' => $e->getTraceAsString(),
        ]);
    }
}
