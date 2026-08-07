<?php

namespace App\Livewire\Superadmin\Tenants;

use App\Models\Tenant;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\DB;
use Livewire\Component;
use Livewire\WithPagination;

class TenantTable extends Component
{
    use WithPagination;

    public string $search = '';

    public string $status = '';

    protected $paginationTheme = 'tailwind';

    public function updating(string $property): void
    {
        if (in_array($property, ['search', 'status'], true)) {
            $this->resetPage();
        }
    }

    public function suspend(string $tenantId): void
    {
        $tenant = Tenant::findOrFail($tenantId);

        if ($tenant->isSystem()) {
            session()->flash('message', "Cannot suspend system tenant '{$tenant->name}'.");
            return;
        }

        $tenant->update([
            'status' => 'suspended',
            'suspended_at' => now(),
            'suspended_reason' => 'Suspended by superadmin',
        ]);

        session()->flash('message', "Tenant '{$tenant->name}' has been suspended.");
    }

    public function reactivate(string $tenantId): void
    {
        $tenant = Tenant::findOrFail($tenantId);
        $tenant->update([
            'status' => 'active',
            'suspended_at' => null,
            'suspended_reason' => null,
        ]);

        session()->flash('message', "Tenant '{$tenant->name}' has been reactivated.");
    }

    public function requestDeletion(string $tenantId): void
    {
        $tenant = Tenant::findOrFail($tenantId);

        if ($tenant->isSystem()) {
            session()->flash('message', "Cannot delete system tenant '{$tenant->name}'.");
            return;
        }

        $tenant->update([
            'status' => 'pending_deletion',
            'deletion_requested_at' => now(),
            'deletion_scheduled_at' => now()->addDays(30),
        ]);

        session()->flash('message', "Tenant '{$tenant->name}' marked for deletion in 30 days.");
    }

    public function cancelDeletion(string $tenantId): void
    {
        $tenant = Tenant::findOrFail($tenantId);
        $tenant->update([
            'status' => 'active',
            'deletion_requested_at' => null,
            'deletion_scheduled_at' => null,
        ]);

        session()->flash('message', "Deletion cancelled for '{$tenant->name}'.");
    }

    public function render(): View
    {
        $tenants = Tenant::query()
            ->with(['domains', 'sector'])
            ->when($this->search !== '', function ($query): void {
                $query->where(function ($sub): void {
                    $sub->where('name', 'like', '%' . $this->search . '%')
                        ->orWhere('slug', 'like', '%' . $this->search . '%')
                        ->orWhere('admin_email', 'like', '%' . $this->search . '%');
                });
            })
            ->when($this->status !== '', function ($query): void {
                $query->where('status', $this->status);
            })
            ->orderByDesc('created_at')
            ->paginate(15);

        $tenantIds = collect($tenants->items())->pluck('id')->all();
        $installedCounts = DB::connection('central')->table('tenant_module')
            ->whereIn('tenant_id', $tenantIds)
            ->where('is_installed', true)
            ->select('tenant_id', DB::raw('COUNT(*) as c'))
            ->groupBy('tenant_id')
            ->pluck('c', 'tenant_id');

        return view('livewire.superadmin.tenants.tenant-table', [
            'tenants' => $tenants,
            'installedCounts' => $installedCounts,
        ])->layout('layouts.superadmin-dashboard', [
            'title' => 'Tenants',
        ]);
    }
}
