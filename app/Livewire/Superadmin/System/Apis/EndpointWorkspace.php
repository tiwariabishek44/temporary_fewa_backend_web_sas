<?php

namespace App\Livewire\Superadmin\System\Apis;

use App\Models\ApiEndpoint;
use Illuminate\Contracts\View\View;
use Livewire\Component;

class EndpointWorkspace extends Component
{
    public int $endpointId;

    public string $tab = 'docs';

    public function mount(int $endpointId, string $tab = 'docs'): void
    {
        $this->endpointId = $endpointId;
        $this->tab = in_array($tab, ['docs', 'try', 'history', 'fixtures', 'tokens'], true)
            ? $tab
            : 'docs';
    }

    public function setTab(string $tab): void
    {
        if (! in_array($tab, ['docs', 'try', 'history', 'fixtures', 'tokens'], true)) {
            return;
        }

        $this->tab = $tab;
    }

    public function render(): View
    {
        $endpoint = ApiEndpoint::with([
            'runs' => fn ($q) => $q->latest('created_at')->limit(1),
        ])->findOrFail($this->endpointId);

        return view('livewire.superadmin.system.apis.endpoint-workspace', [
            'endpoint' => $endpoint,
            'lastRun' => $endpoint->runs->first(),
        ]);
    }
}
