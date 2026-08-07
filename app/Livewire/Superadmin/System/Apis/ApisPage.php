<?php

namespace App\Livewire\Superadmin\System\Apis;

use App\Models\ApiEndpoint;
use App\Models\Tenant;
use App\Models\TenantTestCredential;
use App\Services\Superadmin\ApiTester\TargetTenantResolver;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Artisan;
use Livewire\Attributes\On;
use Livewire\Attributes\Url;
use Livewire\Component;

class ApisPage extends Component
{
    #[Url(as: 'endpoint')]
    public ?int $endpointId = null;

    #[Url(as: 'tab')]
    public string $tab = 'docs';

    protected TargetTenantResolver $tenantResolver;

    public function boot(TargetTenantResolver $tenantResolver): void
    {
        $this->tenantResolver = $tenantResolver;
    }

    #[On('endpoint-selected')]
    public function selectEndpoint(int $id): void
    {
        $this->endpointId = $id;
    }

    public function setTab(string $tab): void
    {
        $this->tab = in_array($tab, ['docs', 'try', 'history', 'fixtures', 'tokens'], true)
            ? $tab
            : 'docs';
    }

    public function setTenant(string $tenantId): void
    {
        try {
            $tenant = Tenant::findOrFail($tenantId);
            $this->tenantResolver->setForActor(auth('superadmin')->user(), $tenant);
            $this->dispatch('tenant-changed');
            $this->dispatch('toast', type: 'success', message: 'Switched to '.$tenant->name);
        } catch (\Throwable $e) {
            $this->dispatch('toast', type: 'error', message: 'Switch failed: '.$e->getMessage());
        }
    }

    public function rotateFromHeader(): void
    {
        try {
            Artisan::call('apis:rotate-test-credentials', [
                '--tenant' => $this->tenantResolver->currentDomain(),
            ]);
            $this->dispatch('toast', type: 'success', message: 'Tokens rotated.');
        } catch (\Throwable $e) {
            $this->dispatch('toast', type: 'error', message: 'Rotation failed: '.$e->getMessage());
        }
    }

    /**
     * Bearer-token quick-copy strip data. Renders at the top of the page so
     * the operator can grab a token for any role from any tab without a
     * round-trip through Try It. Returns an empty collection when the
     * resolved tenant has no test credentials yet.
     *
     * @return Collection<int, array{id:int, label:string, username:string, token:string, last_rotated_at:?\Illuminate\Support\Carbon}>
     */
    public function bearerTokens(): Collection
    {
        try {
            $tenant = $this->tenantResolver->current();
        } catch (\RuntimeException) {
            return collect();
        }

        return TenantTestCredential::query()
            ->where('tenant_id', $tenant->id)
            ->orderBy('label')
            ->get()
            ->map(fn (TenantTestCredential $cred) => [
                'id' => $cred->id,
                'label' => $cred->label,
                'username' => $cred->username,
                'token' => $cred->token_encrypted,
                'last_rotated_at' => $cred->last_rotated_at,
            ]);
    }

    public function render(): View
    {
        $selectedEndpoint = $this->endpointId
            ? ApiEndpoint::find($this->endpointId)
            : null;

        try {
            $currentTenant = $this->tenantResolver->current();
            $targetDomain = $this->tenantResolver->primaryDomainFor($currentTenant);
        } catch (\RuntimeException) {
            $currentTenant = null;
            $targetDomain = null;
        }

        return view('livewire.superadmin.system.apis.apis-page', [
            'selectedEndpoint' => $selectedEndpoint,
            'bearerTokens' => $this->bearerTokens(),
            'currentTenant' => $currentTenant,
            'targetDomain' => $targetDomain,
            'availableTenants' => $this->tenantResolver->listAvailable(),
        ])->layout('layouts.superadmin-dashboard', [
            'title' => 'API Tester',
        ]);
    }
}
