<?php

namespace App\Livewire\Superadmin\System\Apis\Tabs;

use App\Models\ApiEndpointFixture;
use Illuminate\Contracts\View\View;
use Livewire\Component;

class FixturesTab extends Component
{
    public int $endpointId;

    public string $newName = '';

    public int $newStatus = 200;

    public string $newBody = '{}';

    public string $newNotes = '';

    public function mount(int $endpointId): void
    {
        $this->endpointId = $endpointId;
    }

    public function create(): void
    {
        $this->validate([
            'newName' => ['required', 'string', 'max:128'],
            'newStatus' => ['required', 'integer', 'between:100,599'],
            'newBody' => ['required', 'json'],
        ]);

        ApiEndpointFixture::create([
            'api_endpoint_id' => $this->endpointId,
            'name' => $this->newName,
            'response_status' => $this->newStatus,
            'response_headers' => [],
            'response_body' => $this->newBody,
            'notes' => $this->newNotes !== '' ? $this->newNotes : null,
            'created_by_admin_user_id' => auth('superadmin')->id(),
        ]);

        $this->reset(['newName', 'newNotes']);
        $this->newStatus = 200;
        $this->newBody = '{}';

        $this->dispatch('toast', type: 'success', message: 'Fixture created.');
    }

    public function delete(int $id): void
    {
        ApiEndpointFixture::where('id', $id)
            ->where('api_endpoint_id', $this->endpointId)
            ->delete();

        $this->dispatch('toast', type: 'success', message: 'Fixture deleted.');
    }

    public function render(): View
    {
        $fixtures = ApiEndpointFixture::where('api_endpoint_id', $this->endpointId)
            ->orderBy('response_status')
            ->orderBy('name')
            ->get();

        return view('livewire.superadmin.system.apis.tabs.fixtures-tab', [
            'fixtures' => $fixtures,
        ]);
    }
}
