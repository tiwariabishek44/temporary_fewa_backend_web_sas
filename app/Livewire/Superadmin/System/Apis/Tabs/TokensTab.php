<?php

namespace App\Livewire\Superadmin\System\Apis\Tabs;

use App\Models\TenantTestCredential;
use App\Services\Superadmin\ApiTester\TargetTenantResolver;
use App\Services\Superadmin\ApiTester\TesterCredentialSeeder;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Artisan;
use Livewire\Attributes\On;
use Livewire\Component;

class TokensTab extends Component
{
    public bool $rotating = false;

    public bool $seeding = false;

    protected TargetTenantResolver $tenantResolver;

    public function boot(TargetTenantResolver $tenantResolver): void
    {
        $this->tenantResolver = $tenantResolver;
    }

    #[On('tenant-changed')]
    public function refreshOnTenantChange(): void
    {
        // No state to reset; render() re-resolves via boot()-injected resolver each cycle.
    }

    public function seed(TesterCredentialSeeder $seeder): void
    {
        $this->seeding = true;
        try {
            $tenant = $this->tenantResolver->current();
            $count = $seeder->seedFor($tenant);
            $this->dispatch('toast', type: 'success', message: "Seeded {$count} tester users for {$tenant->name}.");
        } catch (\Throwable $e) {
            $this->dispatch('toast', type: 'error', message: 'Seed failed: '.$e->getMessage());
        } finally {
            $this->seeding = false;
        }
    }

    public function rotate(): void
    {
        $this->rotating = true;

        try {
            Artisan::call('apis:rotate-test-credentials', [
                '--tenant' => $this->tenantResolver->currentDomain(),
            ]);
            $this->dispatch('toast', type: 'success', message: 'Tester credentials rotated.');
        } catch (\Throwable $e) {
            $this->dispatch('toast', type: 'error', message: 'Rotation failed: '.$e->getMessage());
        } finally {
            $this->rotating = false;
        }
    }

    public function render(): View
    {
        try {
            $tenant = $this->tenantResolver->current();
            $domain = $this->tenantResolver->primaryDomainFor($tenant);
        } catch (\RuntimeException) {
            $tenant = null;
            $domain = null;
        }

        $credentials = $tenant
            ? TenantTestCredential::where('tenant_id', $tenant->id)
                ->orderBy('label')
                ->get()
            : collect();

        return view('livewire.superadmin.system.apis.tabs.tokens-tab', [
            'credentials' => $credentials,
            'tenant' => $tenant,
            'domain' => $domain,
        ]);
    }
}
