<?php

namespace App\Services\Alerts;

use App\Models\Alert;
use App\Models\AlertAuditLog;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Sweeps `active` alerts whose expires_at has passed and moves them to
 * `archived`. Run once a day from the scheduled artisan command
 * `alerts:archive-expired`. Idempotent — re-running is a no-op.
 */
class AlertExpiryService
{
    public function archiveExpired(): int
    {
        $now = Carbon::now();
        $count = 0;

        Alert::query()
            ->withoutGlobalScopes()
            ->where('status', Alert::STATUS_ACTIVE)
            ->whereNotNull('expires_at')
            ->where('expires_at', '<', $now)
            ->chunkById(200, function ($alerts) use (&$count): void {
                foreach ($alerts as $alert) {
                    DB::transaction(function () use ($alert): void {
                        $alert->status = Alert::STATUS_ARCHIVED;
                        $alert->save();

                        AlertAuditLog::create([
                            'alert_id' => $alert->id,
                            'action' => AlertAuditLog::ACTION_ARCHIVED,
                            'note' => 'Auto-archived after expiry',
                        ]);
                    });
                    $count++;
                }
            });

        return $count;
    }
}
