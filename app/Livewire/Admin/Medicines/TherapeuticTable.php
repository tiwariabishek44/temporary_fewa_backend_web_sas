<?php

namespace App\Livewire\Admin\Medicines;

use App\Livewire\Concerns\GuardsRestrictedDeletes;
use App\Livewire\Concerns\InteractsWithToasts;
use App\Models\Therapeutic;
use App\Services\Medicines\TherapeuticService;
use App\Support\Permissions\PermissionHelper;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

class TherapeuticTable extends Component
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

    public function delete(int $id, TherapeuticService $svc): void
    {
        $therapeutic = Therapeutic::query()->findOrFail($id);

        // Therapeutic soft-deletes, so the generic_therapeutic rows (which are
        // cascadeOnDelete) survive untouched and simply stop resolving — both
        // `Generic::therapeutics()` and `primaryTherapeutic()` exclude trashed
        // classes. Nothing to block on, so this never blocks today; the guard is
        // kept purely as a safety net against future FK changes.
        $this->deleteLookupGuarded(
            label: $therapeutic->name,
            referenceCount: fn () => 0,
            delete: fn () => $svc->delete($therapeutic),
            onSuccess: fn () => $this->toastSuccess('Therapeutic deleted.'),
        );
    }

    public function render()
    {
        $q = Therapeutic::query()->with('systemic:id,name');
        if ($this->search !== '') {
            $escaped = addcslashes($this->search, '%_\\');
            $q->where('name', 'like', '%'.$escaped.'%');
        }

        return view('livewire.admin.medicines.therapeutic-table', [
            'therapeutics' => $q->orderBy('sort_order')->orderBy('name')->paginate(20),
        ])->layout('layouts.dashboard');
    }
}
