<?php

namespace App\Livewire\Admin\Availability;

use App\Models\AvailabilityNetwork;
use App\Services\Availability\AvailabilityMapService;
use App\Support\Permissions\PermissionHelper;
use Illuminate\Contracts\View\View;
use Livewire\Component;

/**
 * Admin per-network Reports page (Phase 5, Task 3): renders
 * AvailabilityMapService::coverageStats()/submissionFunnel() (Task 1) as
 * stat cards + a gap-districts list, plus a link to the CSV export route
 * (Task 2). Read-only — no wire actions, so it just gates mount() and lets
 * render() recompute on every load (both service methods are already cached
 * 5 minutes per network via TenantCache).
 */
class AvailabilityReportsPage extends Component
{
    public int $networkId;

    public function mount(AvailabilityNetwork $network): void
    {
        if (! PermissionHelper::adminCan(auth('admin')->user(), 'availability.view')) {
            abort(403);
        }

        $this->networkId = $network->id;
    }

    public function render(): View
    {
        $network = AvailabilityNetwork::findOrFail($this->networkId);
        $svc = app(AvailabilityMapService::class);

        return view('livewire.admin.availability.availability-reports-page', [
            'network' => $network,
            'coverage' => $svc->coverageStats($network),
            'funnel' => $svc->submissionFunnel($network),
            'exportUrl' => route('admin.availability.networks.reports.export', $network->id),
        ])->layout('layouts.dashboard');
    }
}
