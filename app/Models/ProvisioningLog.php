<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Log;

class ProvisioningLog extends Model
{
    protected $connection = 'central';

    protected $table = 'tenant_provisioning_logs';

    protected $fillable = [
        'tenant_id', 'step', 'status', 'message', 'metadata',
        'started_at', 'finished_at', 'duration_ms',
    ];

    protected $casts = [
        'metadata' => 'array',
        'started_at' => 'datetime',
        'finished_at' => 'datetime',
        'duration_ms' => 'integer',
    ];

    /**
     * Run a step under instrumentation.
     *
     * Idempotent: re-invocations for the same (tenant_id, step) reuse the row,
     * so a retried provisioning job picks up where the previous attempt left off
     * without producing duplicate log entries. A step already marked `done`
     * short-circuits and returns its cached metadata — re-runs of the job after
     * a transient failure (timeout, lost connection) skip already-completed work.
     */
    public static function log(string $tenantId, string $step, callable $work): mixed
    {
        $row = self::where('tenant_id', $tenantId)
            ->where('step', $step)
            ->first();

        if ($row !== null && $row->status === 'done') {
            Log::info("Provisioning step already done, skipping: {$tenantId}/{$step}");
            return $row->metadata ?? [];
        }

        if ($row === null) {
            $row = self::create([
                'tenant_id' => $tenantId,
                'step' => $step,
                'status' => 'started',
                'started_at' => now(),
            ]);
        } else {
            $row->update([
                'status' => 'started',
                'started_at' => now(),
                'finished_at' => null,
                'duration_ms' => null,
                'message' => null,
                'metadata' => null,
            ]);
        }

        $start = microtime(true);
        try {
            $result = $work();
            $row->update([
                'status' => 'done',
                'finished_at' => now(),
                'duration_ms' => (int) ((microtime(true) - $start) * 1000),
                'metadata' => is_array($result) ? $result : null,
            ]);
            return $result;
        } catch (\Throwable $e) {
            $row->update([
                'status' => 'failed',
                'finished_at' => now(),
                'duration_ms' => (int) ((microtime(true) - $start) * 1000),
                'message' => $e->getMessage(),
                'metadata' => self::formatExceptionMetadata($e),
            ]);
            throw $e;
        }
    }

    /**
     * Close out any rows still in `started` state for this tenant. Called from
     * ProvisionTenantJob::failed() to handle external terminations (timeouts,
     * SIGKILL, lost worker) where the per-step try/catch cannot run.
     */
    public static function closeStartedAsFailed(string $tenantId, \Throwable $exception): int
    {
        return self::where('tenant_id', $tenantId)
            ->where('status', 'started')
            ->update([
                'status' => 'failed',
                'finished_at' => now(),
                'message' => $exception->getMessage(),
                'metadata' => self::formatExceptionMetadata($exception),
            ]);
    }

    /**
     * @return array{exception: string, message: string, file: string, line: int, trace: array<int, string>}
     */
    protected static function formatExceptionMetadata(\Throwable $e): array
    {
        $trace = [];
        foreach (array_slice($e->getTrace(), 0, 8) as $frame) {
            $location = ($frame['file'] ?? '?') . ':' . ($frame['line'] ?? '?');
            $callable = ($frame['class'] ?? '') . ($frame['type'] ?? '') . ($frame['function'] ?? '');
            $trace[] = "{$location} {$callable}";
        }

        return [
            'exception' => $e::class,
            'message' => $e->getMessage(),
            'file' => $e->getFile(),
            'line' => $e->getLine(),
            'trace' => $trace,
        ];
    }
}
