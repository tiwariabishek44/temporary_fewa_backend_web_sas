<?php

namespace App\Support\Modules;

final class Module
{
    public function __construct(
        public readonly string $key,
        public readonly string $name,
        public readonly ?string $description,
        public readonly ?string $icon,
        public readonly ?string $color,
        public readonly string $category,
        public readonly string $version,
        public readonly array $defaultSectors,
        public readonly bool $defaultInstall,
        public readonly array $requires,
        public readonly ?string $planCapability,
        public readonly array $onlyTenants = [],
        public readonly bool $suborgCapable = false,
        public readonly bool $sectorExempt = false,
        public readonly array $excludeTenants = [],
    ) {}

    public static function fromArray(string $key, array $data): self
    {
        return new self(
            key: $key,
            name: $data['name'] ?? $key,
            description: $data['description'] ?? null,
            icon: $data['icon'] ?? null,
            color: $data['color'] ?? null,
            category: $data['category'] ?? 'General',
            version: $data['version'] ?? '1.0',
            defaultSectors: $data['default_sectors'] ?? [],
            defaultInstall: (bool) ($data['default_install'] ?? false),
            requires: $data['requires'] ?? [],
            planCapability: $data['plan_capability'] ?? null,
            onlyTenants: $data['only_tenants'] ?? [],
            suborgCapable: (bool) ($data['suborg_capable'] ?? false),
            sectorExempt: (bool) ($data['sector_exempt'] ?? false),
            excludeTenants: $data['exclude_tenants'] ?? [],
        );
    }

    /**
     * The inverse of `only_tenants`: a denylist of tenant slugs that must NEVER
     * hold this module, no matter what the sector pivot says.
     *
     * Why it exists: `only_tenants` can lock a module TO a tenant, but nothing
     * could keep a SHARED, sector-attached module AWAY from one tenant. NCDA
     * sits in the `pharma` sector and `module_sector` wires the generic
     * `business_directory` to `pharma` (tenants `002` and `api` legitimately
     * rely on that row), so `business_directory` kept appearing in NCDA's App
     * Store — one click and the NCDA-only fork `ncda_business_directory` was
     * duplicated again (duplicate sidebar groups, duplicate public pages,
     * duplicate API). Detaching the sector pivot was not an option; excluding
     * the single tenant is.
     *
     * Enforced at visibility (ModuleRegistry::forSector() → App Store +
     * superadmin module list) and at install time
     * (ModuleStateService::guardTenantNotExcluded()). Uninstall is deliberately
     * never blocked — removal must always be possible, and is exactly how an
     * excluded tenant's leftover install row gets cleared.
     */
    public function excludesTenant(?string $tenantSlug): bool
    {
        return $this->excludeTenants !== []
            && $tenantSlug !== null
            && in_array($tenantSlug, $this->excludeTenants, true);
    }

    public function belongsToSector(string $sectorKey): bool
    {
        if (in_array('*', $this->defaultSectors, true)) {
            return true;
        }

        return in_array($sectorKey, $this->defaultSectors, true);
    }

    public function suborgCapable(): bool
    {
        return $this->suborgCapable;
    }
}
