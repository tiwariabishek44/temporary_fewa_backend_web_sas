<?php

namespace App\Livewire\Superadmin\Tenants;

use App\Models\Tenant;
use App\Services\Tenancy\TenantSetupStatus;
use Livewire\Component;

class SetupChecklist extends Component
{
    public Tenant $tenant;

    public function render(TenantSetupStatus $status)
    {
        return view('livewire.superadmin.tenants.setup-checklist', [
            'items' => $status->checklist($this->tenant),
            'complete' => $status->isComplete($this->tenant),
        ]);
    }
}
