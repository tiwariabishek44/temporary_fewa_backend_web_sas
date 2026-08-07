<?php

namespace App\Livewire\Superadmin;

use App\Models\Domain;
use App\Models\Tenant;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\DB;
use Livewire\Component;

class Dashboard extends Component
{
    public function getStatsProperty(): array
    {
        $tenantCount = Tenant::count();
        $activeTenants = Tenant::where('status', 'active')->count();
        $trialTenants = Tenant::where('status', 'trial')->count();
        $suspendedTenants = Tenant::where('status', 'suspended')->count();
        $domainCount = Domain::count();

        // Aggregate member counts across all active tenants
        $totalMembers = 0;
        $tenants = Tenant::where('status', 'active')->get();
        foreach ($tenants as $tenant) {
            try {
                $tenant->run(function () use (&$totalMembers) {
                    $totalMembers += DB::table('users')->count();
                });
            } catch (\Throwable $e) {
                // Skip tenants with inaccessible databases
            }
        }

        return [
            'tenants' => $tenantCount,
            'active_tenants' => $activeTenants,
            'trial_tenants' => $trialTenants,
            'suspended_tenants' => $suspendedTenants,
            'total_members' => $totalMembers,
            'domains' => $domainCount,
        ];
    }

    public function getRecentTenantsProperty()
    {
        return Tenant::with('domains')
            ->orderByDesc('created_at')
            ->limit(5)
            ->get();
    }

    public function render(): View
    {
        return view('livewire.superadmin.dashboard', [
            'stats' => $this->stats,
            'recentTenants' => $this->recentTenants,
        ])->layout('layouts.superadmin-dashboard', [
            'title' => 'Dashboard',
        ]);
    }
}
