<?php

namespace App\Livewire\Superadmin\Tenants;

use App\Jobs\ExportTenantJob;
use App\Models\Tenant;
use App\Models\TenantExport;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\URL;
use Livewire\Component;

class TenantExportsPanel extends Component
{
    public Tenant $tenant;

    public ?string $reason = null;

    public function requestExport(): void
    {
        $this->validate([
            'reason' => ['nullable', 'string', 'max:200'],
        ]);

        $export = TenantExport::create([
            'tenant_id' => $this->tenant->getKey(),
            'requested_by' => Auth::guard('superadmin')->id(),
            'reason' => $this->reason,
            'status' => TenantExport::STATUS_PENDING,
            'storage_disk' => 'tenant_exports',
        ]);

        ExportTenantJob::dispatch($export->id);

        $this->reason = null;
        session()->flash('message', "Export queued (#{$export->id}). The download link will appear once it completes.");
    }

    public function getExportsProperty()
    {
        return TenantExport::where('tenant_id', $this->tenant->getKey())
            ->orderByDesc('id')
            ->limit(20)
            ->get();
    }

    public function downloadUrl(TenantExport $export): ?string
    {
        if (! $export->isDownloadable()) {
            return null;
        }

        return URL::temporarySignedRoute(
            'superadmin.tenants.exports.download',
            $export->expires_at,
            ['export' => $export->id],
        );
    }

    public function render(): View
    {
        return view('livewire.superadmin.tenants.tenant-exports-panel', [
            'exports' => $this->exports,
        ]);
    }
}
