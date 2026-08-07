<?php

namespace App\Livewire\Superadmin\Tenants;

use App\Models\Tenant;
use Livewire\Attributes\Validate;
use Livewire\Component;

class SecretsTab extends Component
{
    public Tenant $tenant;

    #[Validate('required|json')]
    public string $fcmJson = '';

    #[Validate('required|string|max:128')]
    public string $fcmProjectId = '';

    public function mount(Tenant $tenant): void
    {
        $this->tenant = $tenant;
        $this->fcmProjectId = $tenant->getSecret('fcm.project_id') ?? '';
    }

    public function saveFcm(): void
    {
        $this->validate();
        $this->tenant->setSecret('fcm.service_account_json', $this->fcmJson);
        $this->tenant->setSecret('fcm.project_id', $this->fcmProjectId);
        $this->fcmJson = '';
        session()->flash('message', 'FCM credentials saved.');
        $this->dispatch('notify', message: 'FCM credentials saved.');
        $this->tenant->refresh();
    }

    public function clearFcm(): void
    {
        $this->tenant->forgetSecret('fcm.service_account_json');
        $this->tenant->forgetSecret('fcm.project_id');
        session()->flash('message', 'FCM credentials cleared.');
        $this->dispatch('notify', message: 'FCM credentials cleared.');
        $this->tenant->refresh();
    }

    public function render()
    {
        return view('livewire.superadmin.tenants.secrets-tab', [
            'fcmConfigured' => $this->tenant->hasSecret('fcm.service_account_json'),
        ]);
    }
}
