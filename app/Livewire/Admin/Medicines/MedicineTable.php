<?php

namespace App\Livewire\Admin\Medicines;

use App\Livewire\Concerns\InteractsWithToasts;
use App\Models\Company;
use App\Models\Generic;
use App\Models\Medicine;
use App\Models\Unit;
use App\Services\Medicines\MedicineService;
use App\Support\Permissions\PermissionHelper;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

class MedicineTable extends Component
{
    use InteractsWithToasts;
    use WithPagination;

    #[Url(as: 'q', except: '')]
    public string $search = '';

    #[Url(as: 'company', except: null)]
    public ?int $companyId = null;

    #[Url(as: 'generic', except: null)]
    public ?int $genericId = null;

    /**
     * Filters brands by the unit used on ANY of their price rows. Replaces the
     * old `form` filter: a brand's unit moved out of `medicines.form_id` and
     * into `medicine_prices.unit_id`, where it is a per-tier fact.
     */
    #[Url(as: 'unit', except: null)]
    public ?int $unitId = null;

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

    public function updatingCompanyId(): void
    {
        $this->resetPage();
    }

    public function updatingGenericId(): void
    {
        $this->resetPage();
    }

    public function updatingUnitId(): void
    {
        $this->resetPage();
    }

    public function delete(int $id, MedicineService $svc): void
    {
        $m = Medicine::query()->findOrFail($id);
        $svc->delete($m);
        $this->toastSuccess('Medicine deleted.');
    }

    public function render()
    {
        $q = Medicine::query()->with(['company:id,name', 'generic:id,name', 'prices.tier', 'prices.unit']);

        if ($this->search !== '') {
            $escaped = addcslashes($this->search, '%_\\');
            $q->where('name', 'like', '%' . $escaped . '%');
        }

        foreach ([
            'company_id' => $this->companyId,
            'generic_id' => $this->genericId,
        ] as $col => $val) {
            if ($val !== null) {
                $q->where($col, $val);
            }
        }

        if ($this->unitId !== null) {
            $q->whereHas('prices', fn ($p) => $p->where('unit_id', $this->unitId));
        }

        return view('livewire.admin.medicines.medicine-table', [
            'medicines' => $q->orderBy('name')->paginate(20),
            'companies' => Company::query()->where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'generics'  => Generic::query()->where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'units'     => Unit::query()->active()->ordered()->get(['id', 'name']),
        ])->layout('layouts.dashboard');
    }
}
