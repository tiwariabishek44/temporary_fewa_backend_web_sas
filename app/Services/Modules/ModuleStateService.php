<?php

namespace App\Services\Modules;

use App\Events\ModuleStateChanged;
use App\Models\Tenant;
use App\Models\TenantModule;
use App\Services\Modules\Exceptions\HasDependentsException;
use App\Services\Modules\Exceptions\MissingDependenciesException;
use App\Services\Modules\Exceptions\SectorDoesNotAllowException;
use App\Services\Modules\Exceptions\TenantExcludedException;
use App\Support\Modules\ModuleRegistry;

class ModuleStateService
{
    public function setInstalled(Tenant $tenant, string $key, bool $installed, ?int $byAdminUserId = null): void
    {
        $module = ModuleRegistry::get($key);
        if ($module === null) {
            throw new \InvalidArgumentException("Module '{$key}' is not in the manifest.");
        }

        if ($installed) {
            // Denylist first: an excluded tenant may not install the module for
            // ANY reason (sector pivot, sector_exempt, even an only_tenants
            // allowlist), so this outranks every other install guard below.
            $this->guardTenantNotExcluded($tenant, $key);
            $this->guardSectorAllowsModule($tenant, $key);
            $this->guardDependenciesMet($tenant, $key, $module->requires);
        } else {
            // Uninstall is never blocked by the denylist — clearing an excluded
            // tenant's leftover install row is precisely what it is for.
            $this->guardNoDependentsInstalled($tenant, $key);
        }

        $now = now();
        TenantModule::updateOrCreate(
            ['tenant_id' => $tenant->id, 'module_key' => $key],
            [
                'is_installed' => $installed,
                'installed_at' => $installed ? $now : null,
                'uninstalled_at' => $installed ? null : $now,
                'installed_by_admin_user_id' => $byAdminUserId,
                'install_metadata' => $installed ? ['version_at_install' => $module->version] : null,
            ]
        );

        ModuleStateChanged::dispatch($tenant, $key, $installed, $byAdminUserId);
    }

    /** Idempotent first-run module set for a freshly provisioned tenant. */
    public function provisionDefaultsForNewTenant(Tenant $tenant): array
    {
        $sectorKey = $tenant->sector?->key ?? 'generic';

        // forSector() is deliberately called WITHOUT the slug (see its docblock:
        // the null caller must never receive an only_tenants module), so its
        // exclude_tenants subtraction cannot fire here. Re-apply the denylist
        // per-tenant: an excluded module must never auto-install — it would
        // otherwise throw TenantExcludedException out of setInstalled() and
        // abort provisioning, which a module_sector row with
        // override_default_install = 1 makes reachable.
        $modules = ModuleRegistry::forSector($sectorKey)
            ->reject(fn ($module) => $module->excludesTenant($tenant->slug))
            ->values();

        $installed = [];
        foreach ($modules as $module) {
            $override = \DB::connection('central')->table('module_sector')
                ->where('module_key', $module->key)
                ->where('sector_id', $tenant->sector_id)
                ->value('override_default_install');
            $shouldInstall = $override ?? $module->defaultInstall;

            $deps = $module->requires;
            $depsSatisfied = empty($deps) || collect($deps)->every(
                fn (string $d) => in_array($d, $installed, true)
            );
            if (! $shouldInstall || ! $depsSatisfied) {
                continue;
            }

            $this->setInstalled($tenant, $module->key, true);
            $installed[] = $module->key;
        }

        return [
            'installed' => count($installed),
            'visible' => $modules->count(),
            'visible_keys' => $modules->pluck('key')->all(),
            'installed_keys' => $installed,
        ];
    }

    /**
     * Refuse an install of a module whose `exclude_tenants` denylist names this
     * tenant (config/modules.php → Module::excludesTenant()).
     *
     * This is the generic root-cause guard, not an `ncda` special case: any
     * module may declare `exclude_tenants`, and any tenant named there can
     * never install it — regardless of sector membership, `sector_exempt`, or
     * an `only_tenants` allowlist, all of which are evaluated AFTER this.
     * Without it, a shared module that a sector legitimately carries for its
     * other tenants (business_directory ↔ pharma, needed by `002` / `api`)
     * stays one App Store click away from re-appearing on the one tenant that
     * must not have it.
     *
     * Never called on the uninstall path — removal must always be possible.
     */
    private function guardTenantNotExcluded(Tenant $tenant, string $key): void
    {
        if (ModuleRegistry::get($key)?->excludesTenant($tenant->slug) === true) {
            throw new TenantExcludedException($key, $tenant->slug);
        }
    }

    /**
     * Block installs of modules the tenant's sector does not list. Sector is
     * the source of truth for "what this tenant is allowed to use". The
     * request-time gate is permissive for already-installed modules, so this
     * is where new orphans are prevented from entering the system. Existing
     * orphan installs (pivot row exists, sector pivot doesn't) are not
     * disturbed — uninstall paths still work.
     */
    private function guardSectorAllowsModule(Tenant $tenant, string $key): void
    {
        $module = ModuleRegistry::get($key);

        // Tenant-exclusive modules bypass sector gating: only allowlisted
        // tenant(s) may install; everyone else is refused.
        $onlyTenants = $module?->onlyTenants ?? [];
        if ($onlyTenants !== []) {
            if (in_array($tenant->slug, $onlyTenants, true)) {
                return;
            }
            throw new SectorDoesNotAllowException($key, $tenant->sector?->key);
        }

        // sector_exempt modules gate purely on per-tenant install state
        // (see Settings::isModuleEnabled()), so the sector is not the authority
        // for whether they may be installed. A superadmin may install such a
        // module for whichever tenant(s) they choose, regardless of the tenant's
        // sector/module_sector pivot — this is the reusable one-tenant primitive.
        if ($module?->sectorExempt === true) {
            return;
        }

        if ($tenant->sectorAllowsModule($key)) {
            return;
        }

        // Honour the manifest fallback ModuleRegistry::forSector uses: if no
        // pivot row exists for the sector at all (early bootstrap / fresh
        // install / tests with config-only modules), trust the config.
        $sectorKey = $tenant->sector?->key;
        if ($sectorKey !== null) {
            $modules = ModuleRegistry::forSector($sectorKey);
            if ($modules->contains(fn ($m) => $m->key === $key)) {
                return;
            }
        }

        throw new SectorDoesNotAllowException($key, $sectorKey);
    }

    private function guardDependenciesMet(Tenant $tenant, string $key, array $requires): void
    {
        if (empty($requires)) {
            return;
        }

        $installed = TenantModule::where('tenant_id', $tenant->id)
            ->where('is_installed', true)
            ->pluck('module_key')->all();

        $missing = array_values(array_diff($requires, $installed));
        if (! empty($missing)) {
            throw new MissingDependenciesException($key, $missing);
        }
    }

    private function guardNoDependentsInstalled(Tenant $tenant, string $key): void
    {
        $dependents = ModuleRegistry::dependents($key)->pluck('key')->all();
        if (empty($dependents)) {
            return;
        }

        $installedDependents = TenantModule::where('tenant_id', $tenant->id)
            ->where('is_installed', true)
            ->whereIn('module_key', $dependents)
            ->pluck('module_key')->all();

        if (! empty($installedDependents)) {
            throw new HasDependentsException($key, $installedDependents);
        }
    }
}
