<?php

namespace App\Livewire\Admin\Medicines;

use App\Livewire\Concerns\GuardsRestrictedDeletes;
use App\Livewire\Concerns\InteractsWithToasts;
use App\Models\Company;
use App\Models\Medicine;
use App\Services\Medicines\CompanyService;
use App\Support\Permissions\PermissionHelper;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

class CompanyTable extends Component
{
    use GuardsRestrictedDeletes;
    use InteractsWithToasts;
    use WithPagination;

    #[Url(as: 'q', except: '')]
    public string $search = '';

    #[Url(as: 'trashed', except: false)]
    public bool $showTrashed = false;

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

    public function delete(int $id, CompanyService $svc): void
    {
        $c = Company::query()->findOrFail($id);

        $this->deleteLookupGuarded(
            label: $c->name,
            referenceCount: fn () => Medicine::where('company_id', $c->id)->count(),
            delete: fn () => $svc->delete($c),
            onSuccess: fn () => $this->toastSuccess('Company deleted.'),
        );
    }

    public function restore(int $id): void
    {
        $c = Company::onlyTrashed()->findOrFail($id);
        $c->restore();
        $this->toastSuccess('Company restored.');
    }

    public function render()
    {
        $q = $this->showTrashed
            ? Company::onlyTrashed()
            : Company::query();

        if ($this->search !== '') {
            $escaped = addcslashes($this->search, '%_\\');
            $q->where('name', 'like', '%'.$escaped.'%');
        }

        $companies = $q->orderBy('name')->paginate(20);

        return view('livewire.admin.medicines.company-table', [
            'companies' => $companies,
        ])->layout('layouts.dashboard');
    }
}
