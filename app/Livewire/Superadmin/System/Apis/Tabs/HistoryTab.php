<?php

namespace App\Livewire\Superadmin\System\Apis\Tabs;

use App\Models\ApiEndpointFixture;
use App\Models\ApiEndpointRun;
use Illuminate\Contracts\View\View;
use Livewire\Component;

class HistoryTab extends Component
{
    public int $endpointId;

    public ?int $expandedId = null;

    public function mount(int $endpointId): void
    {
        $this->endpointId = $endpointId;
    }

    public function expand(int $runId): void
    {
        $this->expandedId = $this->expandedId === $runId ? null : $runId;
    }

    public function togglePin(int $runId): void
    {
        $run = ApiEndpointRun::where('api_endpoint_id', $this->endpointId)
            ->where('id', $runId)
            ->firstOrFail();

        $run->update(['pinned' => ! $run->pinned]);
    }

    public function promoteToFixture(int $runId, string $name): void
    {
        $run = ApiEndpointRun::where('api_endpoint_id', $this->endpointId)
            ->where('id', $runId)
            ->firstOrFail();

        ApiEndpointFixture::updateOrCreate(
            ['api_endpoint_id' => $run->api_endpoint_id, 'name' => $name],
            [
                'request_payload' => $run->request_body
                    ? (json_decode((string) $run->request_body, true) ?: null)
                    : null,
                'response_status' => $run->response_status,
                'response_headers' => $run->response_headers ?? [],
                'response_body' => $run->response_body,
                'pinned_from_run_id' => $run->id,
                'created_by_admin_user_id' => auth('superadmin')->id(),
            ]
        );

        $this->dispatch('toast', type: 'success', message: 'Promoted to fixture.');
    }

    public function render(): View
    {
        $runs = ApiEndpointRun::where('api_endpoint_id', $this->endpointId)
            ->latest()
            ->limit(50)
            ->with('actor')
            ->get();

        return view('livewire.superadmin.system.apis.tabs.history-tab', [
            'runs' => $runs,
        ]);
    }
}
