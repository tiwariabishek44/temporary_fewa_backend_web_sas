<?php

namespace App\Services\Superadmin\ApiTester;

use App\Models\SuperadminUser;
use App\Models\Tenant;
use Illuminate\Support\Collection;
use RuntimeException;

class TargetTenantResolver
{
    public function current(?SuperadminUser $actor = null): Tenant
    {
        $actor ??= auth('superadmin')->user();

        if ($actor?->preferred_api_tester_tenant_id) {
            $tenant = Tenant::find($actor->preferred_api_tester_tenant_id);
            if ($tenant) {
                return $tenant;
            }
        }

        return $this->fallback();
    }

    public function currentDomain(?SuperadminUser $actor = null): string
    {
        return $this->primaryDomainFor($this->current($actor));
    }

    /** @return Collection<int, Tenant> */
    public function listAvailable(): Collection
    {
        return Tenant::where('status', 'active')
            ->orderByDesc('is_system')
            ->orderBy('name')
            ->with(['domains' => fn ($q) => $q->orderBy('id')])
            ->get();
    }

    public function setForActor(SuperadminUser $actor, Tenant $tenant): void
    {
        $actor->update(['preferred_api_tester_tenant_id' => $tenant->id]);
    }

    public function primaryDomainFor(Tenant $tenant): string
    {
        $domain = $tenant->relationLoaded('domains')
            ? $tenant->domains->sortBy('id')->first()
            : $tenant->domains()->orderBy('id')->first();

        if (! $domain) {
            throw new RuntimeException("Tenant {$tenant->id} has no domains.");
        }

        $slug = $domain->domain;

        // Domains table stores bare subdomain slugs (e.g. "ncda"). Reconstruct
        // the FQDN by appending the first central domain that contains a dot.
        if (! str_contains($slug, '.')) {
            $central = collect(config('tenancy.central_domains', []))
                ->first(fn (string $d) => str_contains($d, '.'));

            if ($central) {
                return $slug.'.'.$central;
            }
        }

        return $slug;
    }

    private function fallback(): Tenant
    {
        $configDomain = config('platform.api_tester.target_tenant_domain', 'test.fewaoms.com');
        $byConfig = Tenant::whereHas('domains', fn ($q) => $q->where('domain', $configDomain))->first();
        if ($byConfig) {
            return $byConfig;
        }

        $systemTenant = Tenant::where('status', 'active')->where('is_system', true)->orderBy('name')->first();
        if ($systemTenant) {
            return $systemTenant;
        }

        $any = Tenant::where('status', 'active')->orderBy('name')->first();
        if ($any) {
            return $any;
        }

        throw new RuntimeException('No tenants available for API tester.');
    }
}
