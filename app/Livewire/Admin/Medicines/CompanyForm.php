<?php

namespace App\Livewire\Admin\Medicines;

use App\Livewire\Concerns\InteractsWithToasts;
use App\Models\Company;
use App\Services\Medicines\CompanyService;
use App\Support\Permissions\PermissionHelper;
use Livewire\Attributes\Validate;
use Livewire\Component;

class CompanyForm extends Component
{
    use InteractsWithToasts;

    public ?int $companyId = null;

    #[Validate('required|string|max:255')]
    public string $name = '';

    #[Validate('nullable|string|size:2')]
    public ?string $country = null;

    public bool $is_active = true;

    public function mount(?int $id = null): void
    {
        // Independent gate — mirrors the sibling Table components. The route
        // middleware today keeps unpermitted admins out, but that does not run
        // when this full-page form is mounted from another surface, so it must
        // refuse on its own.
        abort_unless(
            PermissionHelper::adminCan(auth('admin')->user(), 'medicines.manage'),
            403
        );

        if ($id) {
            $c = Company::query()->findOrFail($id);
            $this->companyId = $c->id;
            $this->name = $c->name;
            $this->country = $c->country;
            $this->is_active = (bool) $c->is_active;
        }
    }

    public function save(CompanyService $svc): void
    {
        $data = $this->validate();

        if ($this->companyId) {
            $c = Company::query()->findOrFail($this->companyId);
            $svc->update($c, array_merge($data, ['is_active' => $this->is_active]));
            $this->toastSuccess('Company updated.');
        } else {
            $c = $svc->create(array_merge($data, ['is_active' => $this->is_active]));
            $this->companyId = $c->id;
            $this->toastSuccess('Company created.');
        }

        $this->redirect(route('admin.medicines.companies.index'), navigate: true);
    }

    public function render()
    {
        return view('livewire.admin.medicines.company-form')->layout('layouts.dashboard');
    }
}
