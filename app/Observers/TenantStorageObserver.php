<?php

namespace App\Observers;

use App\Exceptions\StorageQuotaExceeded;
use App\Models\Tenant;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

class TenantStorageObserver
{
    public function recordPut(string $disk, string $path, int $bytes, ?int $previousBytes = null): void
    {
        $tenant = tenant();
        if ($tenant === null) {
            return;
        }

        $delta = $bytes - ($previousBytes ?? 0);
        if ($delta === 0) {
            return;
        }

        $limit = $this->limitBytes(\App\Models\Tenant::find($tenant->id));

        if ($limit === null) {
            // No limit — just count.
            \App\Models\Tenant::where('id', $tenant->id)->increment('storage_used_bytes', $delta);
            return;
        }

        // Atomic conditional update: only increment if the new total would stay under the limit.
        $updated = \App\Models\Tenant::where('id', $tenant->id)
            ->whereRaw('storage_used_bytes + ? <= ?', [$delta, $limit])
            ->update(['storage_used_bytes' => \DB::raw("storage_used_bytes + {$delta}")]);

        if ($updated === 0) {
            $current = (int) \App\Models\Tenant::where('id', $tenant->id)->value('storage_used_bytes');
            throw new \App\Exceptions\StorageQuotaExceeded($tenant->id, $current + $delta, $limit);
        }
    }

    public function recordDelete(int $bytes): void
    {
        $tenant = tenant();
        if ($tenant === null || $bytes <= 0) {
            return;
        }
        Tenant::where('id', $tenant->id)->decrement('storage_used_bytes', $bytes);
    }

    private function limitBytes(Tenant $tenant): ?int
    {
        // Test override takes precedence (stored as a virtual column in tenants.data).
        $override = $tenant->getAttribute('quota_override_bytes');
        if ($override !== null) {
            return (int) $override;
        }

        // Real plan limit from active subscription.
        // The plans table stores storage in max_storage_gb; convert to bytes.
        // Wrapped in try/catch so missing tables degrade gracefully to no limit.
        try {
            $maxStorageGb = DB::connection('central')
                ->table('tenant_subscriptions as s')
                ->join('plans as p', 'p.id', '=', 's.plan_id')
                ->where('s.tenant_id', $tenant->id)
                ->whereIn('s.status', ['active', 'trial'])
                ->orderByDesc('s.id')
                ->value('p.max_storage_gb');

            return $maxStorageGb !== null ? (int) ($maxStorageGb * 1024 * 1024 * 1024) : null;
        } catch (QueryException) {
            return null;
        }
    }
}
