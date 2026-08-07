<?php

namespace App\Livewire\Superadmin\Analytics;

use App\Models\Tenant;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Livewire\Component;

class AnalyticsPage extends Component
{
    public string $activeTab = 'overview';

    public int $rangeDays = 30;

    public function switchTab(string $tab): void
    {
        $this->activeTab = $tab;
    }

    public function setRange(int $days): void
    {
        $this->rangeDays = in_array($days, [7, 30, 90, 180, 365], true) ? $days : 30;
    }

    public function getOverviewProperty(): array
    {
        $tenants = DB::connection('central')->table('tenants')
            ->selectRaw('status, count(*) as c')
            ->whereNull('deleted_at')
            ->groupBy('status')
            ->pluck('c', 'status');

        $mrr = (float) DB::connection('central')->table('tenant_subscriptions as s')
            ->join('plans as p', 'p.id', '=', 's.plan_id')
            ->whereIn('s.status', ['active', 'trial'])
            ->selectRaw('SUM(CASE WHEN s.billing_cycle = \'yearly\' THEN p.price_yearly / 12 ELSE p.price_monthly END) as mrr')
            ->value('mrr') ?? 0;

        $arr = $mrr * 12;

        $invoiceStats = DB::connection('central')->table('tenant_invoices')
            ->selectRaw('
                SUM(CASE WHEN status = \'paid\' THEN total ELSE 0 END) as revenue_paid,
                SUM(CASE WHEN status = \'overdue\' THEN total ELSE 0 END) as overdue_amount,
                COUNT(CASE WHEN status = \'overdue\' THEN 1 END) as overdue_count,
                COUNT(CASE WHEN status = \'paid\' THEN 1 END) as paid_count
            ')
            ->first();

        return [
            'tenant_total' => array_sum($tenants->all()),
            'tenant_active' => (int) ($tenants['active'] ?? 0),
            'tenant_trial' => (int) ($tenants['trial'] ?? 0),
            'tenant_suspended' => (int) ($tenants['suspended'] ?? 0),
            'tenant_pending_deletion' => (int) ($tenants['pending_deletion'] ?? 0),
            'mrr' => round($mrr, 2),
            'arr' => round($arr, 2),
            'revenue_paid' => round((float) ($invoiceStats->revenue_paid ?? 0), 2),
            'overdue_amount' => round((float) ($invoiceStats->overdue_amount ?? 0), 2),
            'overdue_count' => (int) ($invoiceStats->overdue_count ?? 0),
            'paid_count' => (int) ($invoiceStats->paid_count ?? 0),
        ];
    }

    /**
     * Per-tenant snapshot used by the "Tenants" tab. Members are counted live
     * by switching into each tenant DB; failures are tolerated so one bad
     * tenant does not break the whole table.
     */
    public function getTenantBreakdownProperty(): array
    {
        $tenants = Tenant::on('central')
            ->with(['domains' => fn ($q) => $q->where('is_primary', true)])
            ->whereNull('deleted_at')
            ->orderBy('name')
            ->get();

        $rows = [];
        foreach ($tenants as $tenant) {
            $row = [
                'id' => $tenant->id,
                'name' => $tenant->name,
                'status' => $tenant->status,
                'created_at' => $tenant->created_at,
                'members' => null,
                'admins' => null,
                'storage_mb' => round(($tenant->storage_used_bytes ?? 0) / 1048576, 1),
                'plan' => null,
                'mrr' => 0.0,
            ];

            $sub = DB::connection('central')->table('tenant_subscriptions as s')
                ->join('plans as p', 'p.id', '=', 's.plan_id')
                ->where('s.tenant_id', $tenant->id)
                ->whereIn('s.status', ['active', 'trial'])
                ->selectRaw('p.name, p.price_monthly, p.price_yearly, s.billing_cycle')
                ->orderByDesc('s.id')
                ->first();

            if ($sub !== null) {
                $row['plan'] = $sub->name;
                $row['mrr'] = (float) ($sub->billing_cycle === 'yearly'
                    ? ($sub->price_yearly ?? 0) / 12
                    : ($sub->price_monthly ?? 0));
            }

            try {
                $tenant->run(function () use (&$row) {
                    $row['members'] = (int) DB::table('users')->count();
                    $row['admins'] = (int) DB::table('admin_users')->count();
                });
            } catch (\Throwable $e) {
                // Tenant DB unreachable — leave nulls.
            }

            $rows[] = $row;
        }

        return $rows;
    }

    /**
     * Stacked daily usage across the last `rangeDays` days. Returns a list
     * of { date, sms_sent, ai_calls, storage_bytes, api_calls } rows summed
     * across every tenant.
     */
    public function getUsageSeriesProperty(): array
    {
        $since = Carbon::today()->subDays($this->rangeDays - 1);

        return DB::connection('central')->table('usage_records')
            ->selectRaw('date,
                SUM(sms_sent) as sms_sent,
                SUM(ai_calls) as ai_calls,
                SUM(storage_bytes) as storage_bytes,
                SUM(api_calls) as api_calls,
                SUM(active_members) as active_members')
            ->where('date', '>=', $since->toDateString())
            ->groupBy('date')
            ->orderBy('date')
            ->get()
            ->map(fn ($r) => [
                'date' => $r->date,
                'sms_sent' => (int) $r->sms_sent,
                'ai_calls' => (int) $r->ai_calls,
                'storage_bytes' => (int) $r->storage_bytes,
                'api_calls' => (int) $r->api_calls,
                'active_members' => (int) $r->active_members,
            ])
            ->all();
    }

    /**
     * Tenant signup growth: how many tenants were created per day for the
     * selected range. Soft-deleted tenants are included so the original
     * acquisition curve is preserved.
     */
    public function getGrowthSeriesProperty(): array
    {
        $since = Carbon::today()->subDays($this->rangeDays - 1);

        $created = DB::connection('central')->table('tenants')
            ->selectRaw('DATE(created_at) as date, COUNT(*) as c')
            ->where('created_at', '>=', $since)
            ->groupBy('date')
            ->orderBy('date')
            ->pluck('c', 'date');

        $signups = DB::connection('central')->table('signup_requests')
            ->selectRaw('DATE(created_at) as date, COUNT(*) as c')
            ->where('created_at', '>=', $since)
            ->groupBy('date')
            ->orderBy('date')
            ->pluck('c', 'date');

        $rows = [];
        for ($i = 0; $i < $this->rangeDays; $i++) {
            $d = $since->copy()->addDays($i)->toDateString();
            $rows[] = [
                'date' => $d,
                'tenants_created' => (int) ($created[$d] ?? 0),
                'signup_requests' => (int) ($signups[$d] ?? 0),
            ];
        }

        return $rows;
    }

    public function render(): View
    {
        return view('livewire.superadmin.analytics.analytics-page', [
            'overview' => $this->overview,
            'tenantBreakdown' => $this->tenantBreakdown,
            'usageSeries' => $this->usageSeries,
            'growthSeries' => $this->growthSeries,
        ])->layout('layouts.superadmin-dashboard', [
            'title' => 'Analytics',
        ]);
    }
}
