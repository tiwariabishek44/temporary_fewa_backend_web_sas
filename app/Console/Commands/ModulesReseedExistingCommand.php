<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\Sector;
use App\Models\Tenant;
use App\Models\TenantModule;
use App\Services\Modules\Exceptions\MissingDependenciesException;
use App\Services\Modules\Exceptions\TenantExcludedException;
use App\Services\Modules\ModuleStateService;
use App\Support\Modules\Module;
use App\Support\Modules\ModuleRegistry;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class ModulesReseedExistingCommand extends Command
{
    protected $signature = 'modules:reseed-existing
        {--tenant=all : Tenant id, or "all" for every tenant}
        {--sector= : Limit to tenants in this sector key}
        {--dry-run : Print what would change without writing}';

    protected $description = 'Backfill tenant_module rows for sector-visible modules that have no row yet. Additive only — never uninstalls modules an admin already removed.';

    public function handle(ModuleStateService $service): int
    {
        $tenants = $this->resolveTenants();
        if ($tenants->isEmpty()) {
            $this->warn('No matching tenants found.');

            return self::SUCCESS;
        }

        $dryRun = (bool) $this->option('dry-run');
        $totals = ['installed' => 0, 'recorded_skipped' => 0, 'deps_skipped' => 0];

        $this->table(
            ['Tenant', 'Sector', '+Installed', '+Recorded (off)', 'Skipped (deps)'],
            $tenants->map(fn (Tenant $tenant) => $this->processTenant($tenant, $service, $dryRun, $totals))->all(),
        );

        $this->newLine();
        $this->info(sprintf(
            '%s totals — installed: %d, recorded as not-installed: %d, skipped (unmet deps): %d',
            $dryRun ? 'DRY-RUN' : 'Applied',
            $totals['installed'],
            $totals['recorded_skipped'],
            $totals['deps_skipped'],
        ));

        return self::SUCCESS;
    }

    /** @return \Illuminate\Support\Collection<int, Tenant> */
    private function resolveTenants(): \Illuminate\Support\Collection
    {
        $tenantOpt = (string) $this->option('tenant');
        $sectorOpt = $this->option('sector');

        $query = Tenant::query()->with('sector');

        if ($tenantOpt !== 'all' && $tenantOpt !== '') {
            $query->whereKey($tenantOpt);
        }

        if (is_string($sectorOpt) && $sectorOpt !== '') {
            $sector = Sector::where('key', $sectorOpt)->first();
            if ($sector === null) {
                $this->error("Unknown sector key: {$sectorOpt}");

                return collect();
            }
            $query->where('sector_id', $sector->id);
        }

        return $query->get();
    }

    /**
     * @param  array<string, int>  $totals  passed by reference via closure-style array merge
     * @return array<int, string>
     */
    private function processTenant(Tenant $tenant, ModuleStateService $service, bool $dryRun, array &$totals): array
    {
        $sectorKey = $tenant->sector?->key ?? 'generic';
        // forSector() is called WITHOUT the slug (see its docblock: the null
        // caller must never receive an only_tenants module), so its
        // exclude_tenants subtraction cannot fire here. Re-apply the denylist
        // per-tenant — exactly as ModuleStateService::provisionDefaultsForNewTenant()
        // does — so an excluded module is never even a reseed candidate. Without
        // this, a module_sector row with override_default_install = 1 would make
        // setInstalled() throw TenantExcludedException and abort the reseed for
        // every remaining tenant.
        $modules = ModuleRegistry::forSector($sectorKey)
            ->reject(fn (Module $module) => $module->excludesTenant($tenant->slug))
            ->values();

        $existingKeys = TenantModule::where('tenant_id', $tenant->id)
            ->pluck('module_key')
            ->all();

        $installedKeys = TenantModule::where('tenant_id', $tenant->id)
            ->where('is_installed', true)
            ->pluck('module_key')
            ->all();

        $sectorOverrides = DB::connection('central')->table('module_sector')
            ->where('sector_id', $tenant->sector_id)
            ->pluck('override_default_install', 'module_key');

        $perTenant = ['installed' => 0, 'recorded_skipped' => 0, 'deps_skipped' => 0];

        foreach ($modules as $module) {
            /** @var Module $module */
            if (in_array($module->key, $existingKeys, true)) {
                continue;
            }

            $shouldInstall = $sectorOverrides->get($module->key) ?? $module->defaultInstall;

            if (! $shouldInstall) {
                $perTenant['recorded_skipped']++;
                if (! $dryRun) {
                    TenantModule::create([
                        'tenant_id' => $tenant->id,
                        'module_key' => $module->key,
                        'is_installed' => false,
                    ]);
                }

                continue;
            }

            // Dependency guard — skip if a required module isn't already installed.
            $depsMet = empty($module->requires)
                || collect($module->requires)->every(fn (string $d) => in_array($d, $installedKeys, true));

            if (! $depsMet) {
                $perTenant['deps_skipped']++;
                $this->warn("  {$tenant->id}: skipped '{$module->key}' (requires: ".implode(', ', $module->requires).')');

                continue;
            }

            $perTenant['installed']++;
            if (! $dryRun) {
                try {
                    $service->setInstalled($tenant, $module->key, true, null);
                    $installedKeys[] = $module->key;
                } catch (MissingDependenciesException $e) {
                    $perTenant['installed']--;
                    $perTenant['deps_skipped']++;
                    $this->warn("  {$tenant->id}: skipped '{$module->key}' (deps not met at write time: ".implode(', ', $e->missing).')');
                } catch (TenantExcludedException $e) {
                    // Belt-and-braces: the reject() above already drops excluded
                    // modules, so this should be unreachable — but a single
                    // refusal must never abort the whole fleet-wide reseed.
                    $perTenant['installed']--;
                    $this->warn("  {$tenant->id}: skipped '{$module->key}' (excluded for this tenant — exclude_tenants)");
                }
            }
        }

        foreach ($perTenant as $k => $v) {
            $totals[$k] += $v;
        }

        return [
            $tenant->slug ?? $tenant->id,
            $sectorKey,
            (string) $perTenant['installed'],
            (string) $perTenant['recorded_skipped'],
            (string) $perTenant['deps_skipped'],
        ];
    }
}
