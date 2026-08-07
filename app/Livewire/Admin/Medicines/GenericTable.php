<?php

namespace App\Livewire\Admin\Medicines;

use App\Livewire\Concerns\GuardsRestrictedDeletes;
use App\Livewire\Concerns\InteractsWithToasts;
use App\Models\Generic;
use App\Models\Medicine;
use App\Services\Medicines\GenericService;
use App\Support\Permissions\PermissionHelper;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

class GenericTable extends Component
{
    use GuardsRestrictedDeletes;
    use InteractsWithToasts;
    use WithPagination;

    #[Url(as: 'q', except: '')]
    public string $search = '';

    #[Url(as: 'therapeutic', except: null)]
    public ?int $therapeuticId = null;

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

    public function updatingTherapeuticId(): void
    {
        $this->resetPage();
    }

    public function delete(int $id, GenericService $svc): void
    {
        $g = Generic::query()->findOrFail($id);

        $this->deleteLookupGuarded(
            label: $g->name,
            referenceCount: fn () => Medicine::where('generic_id', $g->id)->count(),
            delete: fn () => $svc->delete($g),
            onSuccess: fn () => $this->toastSuccess('Generic deleted.'),
        );
    }

    public function render()
    {
        // Columns MUST be table-qualified: primaryTherapeutic is a HasOneThrough,
        // so it always JOINs generic_therapeutic, and a bare `id` is ambiguous
        // (MySQL 1052 -> 500). The `relation:id,name` shorthand cannot be used here.
        $q = Generic::query()->with([
            'primaryTherapeutic' => fn ($t) => $t->select('therapeutics.id', 'therapeutics.name'),
        ]);

        if ($this->search !== '') {
            $escaped = addcslashes($this->search, '%_\\');
            $q->where('name', 'like', '%'.$escaped.'%');
        }

        // Filters across ALL of the generic's classes, not just its primary one —
        // otherwise a generic whose 2nd class is "Antacids" would vanish from the
        // "Antacids" filter.
        if ($this->therapeuticId !== null) {
            $q->whereHas('therapeutics', fn ($t) => $t->where('therapeutics.id', $this->therapeuticId));
        }

        return view('livewire.admin.medicines.generic-table', [
            'generics' => $q->orderBy('name')->paginate(20),
        ])->layout('layouts.dashboard');
    }
}
