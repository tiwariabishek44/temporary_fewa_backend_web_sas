<?php

namespace App\Services\Billing;

use App\Models\PlatformSetting;
use App\Models\Tenant;
use App\Models\TenantInvoice;
use App\Models\TenantSubscription;
use Illuminate\Support\Facades\Log;

/**
 * Dunning: walks unpaid invoices and advances tenant/subscription state when
 * grace windows lapse. Three thresholds (in days past invoice due_date):
 *   - mark invoice as overdue:  immediately on first day past due
 *   - subscription past_due:    after `past_due_after_days`
 *   - tenant suspended:         after `suspend_after_days`
 *
 * Both are admin-configurable via platform settings.
 */
class DunningService
{
    /**
     * @return array{overdue:int, past_due:int, suspended:int}
     */
    public function run(): array
    {
        $today = now()->startOfDay();

        $pastDueAfter = (int) PlatformSetting::get(
            'billing.dunning.past_due_after_days',
            PlatformSetting::DEFAULTS['billing.dunning.past_due_after_days'],
        );

        $suspendAfter = (int) PlatformSetting::get(
            'billing.dunning.suspend_after_days',
            PlatformSetting::DEFAULTS['billing.dunning.suspend_after_days'],
        );

        $overdueCount = $this->markOverdueInvoices($today);
        $pastDueCount = $this->advancePastDueSubscriptions($today, $pastDueAfter);
        $suspendedCount = $this->suspendTenants($today, $suspendAfter);

        Log::info("Dunning pass complete: overdue={$overdueCount} past_due={$pastDueCount} suspended={$suspendedCount}");

        return [
            'overdue' => $overdueCount,
            'past_due' => $pastDueCount,
            'suspended' => $suspendedCount,
        ];
    }

    /**
     * Any sent invoice past its due_date becomes 'overdue'.
     */
    protected function markOverdueInvoices(\Illuminate\Support\Carbon $today): int
    {
        return TenantInvoice::where('status', 'sent')
            ->whereDate('due_date', '<', $today)
            ->update(['status' => 'overdue']);
    }

    /**
     * Subscriptions whose oldest unpaid invoice is past due_date + threshold
     * become past_due.
     */
    protected function advancePastDueSubscriptions(\Illuminate\Support\Carbon $today, int $thresholdDays): int
    {
        $cutoff = $today->copy()->subDays($thresholdDays);

        $tenantIds = TenantInvoice::whereIn('status', ['sent', 'overdue'])
            ->whereDate('due_date', '<=', $cutoff)
            ->distinct()
            ->pluck('tenant_id')
            ->all();

        if ($tenantIds === []) {
            return 0;
        }

        return TenantSubscription::whereIn('tenant_id', $tenantIds)
            ->where('status', 'active')
            ->update(['status' => 'past_due']);
    }

    /**
     * Tenants with overdue invoices older than the suspend threshold get the
     * tenants.status flipped to 'suspended' (which the tenant request lifecycle
     * already handles by serving the suspension page).
     */
    protected function suspendTenants(\Illuminate\Support\Carbon $today, int $thresholdDays): int
    {
        $cutoff = $today->copy()->subDays($thresholdDays);

        $tenantIds = TenantInvoice::whereIn('status', ['sent', 'overdue'])
            ->whereDate('due_date', '<=', $cutoff)
            ->distinct()
            ->pluck('tenant_id')
            ->all();

        if ($tenantIds === []) {
            return 0;
        }

        $count = 0;
        Tenant::whereIn('id', $tenantIds)
            ->whereIn('status', ['active', 'trial'])
            ->each(function (Tenant $tenant) use (&$count): void {
                $tenant->update([
                    'status' => 'suspended',
                    'suspended_at' => now(),
                    'suspended_reason' => 'Auto-suspended by billing: invoice unpaid past dunning threshold.',
                ]);
                $count++;
            });

        return $count;
    }
}
