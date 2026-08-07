<?php

namespace App\Livewire\Admin\Medicines;

use App\Livewire\Concerns\GuardsRestrictedDeletes;
use App\Livewire\Concerns\InteractsWithToasts;
use App\Models\Systemic;
use App\Models\Therapeutic;
use App\Services\Medicines\SystemicService;
use App\Support\Permissions\PermissionHelper;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

class SystemicTable extends Component
{
    use GuardsRestrictedDeletes;
    use InteractsWithToasts;
    use WithPagination;

    #[Url(as: 'q', except: '')]
    public string $search = '';

    /**
     * Independent gate — does NOT rely on the caller. The route middleware and
     * MedicinesPage's clamp both keep unpermitted admins away from this component
     * today, but neither runs when it is mounted from a NEW surface (another page,
     * a modal, a dashboard widget). This component must refuse on its own.
     */
    public function mount(): void
    {
        abort_unless(
            PermissionHelper::adminCan(auth('admin')->user(), 'medicines.manage'),
            403
        );
    }

    public function updatingSearch(): void
    {
        $this->resetPage();
    }

    public function delete(int $id, SystemicService $svc): void
    {
        $systemic = Systemic::query()->findOrFail($id);

        $this->deleteLookupGuarded(
            label: $systemic->name,
            referenceCount: fn () => Therapeutic::where('systemic_id', $systemic->id)->count()
                + Systemic::where('parent_id', $systemic->id)->count(),
            delete: fn () => $svc->delete($systemic),
            onSuccess: fn () => $this->toastSuccess('Systemic deleted.'),
        );
    }

    public function render()
    {
        $q = Systemic::query()->with('parent:id,name');
        if ($this->search !== '') {
            $escaped = addcslashes($this->search, '%_\\');
            $q->where('name', 'like', '%'.$escaped.'%');
        }

        return view('livewire.admin.medicines.systemic-table', [
            'systemics' => $q->orderBy('sort_order')->orderBy('name')->paginate(20),
        ])->layout('layouts.dashboard');
    }
}
