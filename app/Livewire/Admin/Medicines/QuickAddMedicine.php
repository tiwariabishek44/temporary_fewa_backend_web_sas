<?php

namespace App\Livewire\Admin\Medicines;

use App\Livewire\Concerns\InteractsWithToasts;
use App\Models\Company;
use App\Services\Medicines\CompanyService;
use App\Services\Medicines\MedicineService;
use App\Support\Permissions\PermissionHelper;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Validate;
use Livewire\Component;

/**
 * Quick-add medicine modal — collects only Name + Company, creates an
 * inactive draft, and redirects to the detail/edit page to fill the rest.
 * Company is a searchable typeahead of existing companies with an inline
 * "+ Add new company" affordance. Lives next to the shell's New-Medicine
 * button (one button toggles the modal).
 */
class QuickAddMedicine extends Component
{
    use InteractsWithToasts;

    public bool $open = false;

    #[Validate('required|string|max:255')]
    public string $name = '';

    #[Validate('required|integer|exists:companies,id')]
    public ?int $companyId = null;

    /** Free-text search for the company typeahead. */
    public string $companySearch = '';

    /** Inline new-company form toggle + value. */
    public bool $showNewCompany = false;

    #[Validate('required|string|max:255')]
    public string $newCompanyName = '';

    /**
     * Independent gate — does NOT rely on the caller. This is the only WRITE in
     * the shell's header (it CREATES medicines, and inline companies), and it is
     * rendered next to the New-Medicine button rather than into a panel, so the
     * panel-shaped tamper tests structurally could not see it. The route
     * middleware and MedicinesPage's clamp both keep unpermitted admins away
     * today, but neither runs when it is mounted from a NEW surface. It must
     * refuse on its own.
     */
    public function mount(): void
    {
        abort_unless(
            PermissionHelper::adminCan(auth('admin')->user(), 'medicines.manage'),
            403
        );
    }

    public function openModal(): void
    {
        $this->reset(['name', 'companyId', 'companySearch', 'showNewCompany', 'newCompanyName']);
        $this->resetValidation();
        $this->open = true;
    }

    public function closeModal(): void
    {
        $this->open = false;
        $this->showNewCompany = false;
        $this->resetValidation();
    }

    public function selectCompany(int $companyId): void
    {
        $this->companyId = $companyId;
        $this->companySearch = (string) Company::query()->whereKey($companyId)->value('name');
        $this->resetValidation('companyId');
    }

    public function clearCompany(): void
    {
        $this->companyId = null;
        $this->companySearch = '';
    }

    public function showNewCompanyForm(): void
    {
        $this->showNewCompany = true;
        $this->newCompanyName = trim($this->companySearch);
    }

    public function cancelNewCompany(): void
    {
        $this->showNewCompany = false;
        $this->newCompanyName = '';
        $this->resetValidation('newCompanyName');
    }

    public function createCompany(CompanyService $svc): void
    {
        $this->validateOnly('newCompanyName');

        $company = $svc->create([
            'name' => trim($this->newCompanyName),
            'is_active' => true,
        ]);

        $this->companyId = $company->id;
        $this->companySearch = $company->name;
        $this->showNewCompany = false;
        $this->newCompanyName = '';
        $this->resetValidation();

        $this->toastSuccess(__('medicines.company_created'));
    }

    public function save(MedicineService $svc)
    {
        $this->validateOnly('name');
        $this->validateOnly('companyId');

        $medicine = $svc->createDraft(trim($this->name), (int) $this->companyId);

        $this->toastSuccess(__('medicines.draft_created'));

        return $this->redirect(
            route('admin.medicines.medicines.edit', $medicine->id),
            navigate: true,
        );
    }

    public function render(): View
    {
        $companies = Company::query()
            ->where('is_active', true)
            ->when($this->companySearch !== '', function ($q) {
                $escaped = addcslashes($this->companySearch, '%_\\');
                $q->where('name', 'like', '%'.$escaped.'%');
            })
            ->orderBy('name')
            ->limit(15)
            ->get(['id', 'name']);

        return view('livewire.admin.medicines.quick-add-medicine', [
            'companies' => $companies,
        ]);
    }
}
