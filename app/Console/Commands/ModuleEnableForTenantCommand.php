<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\Tenant;
use App\Models\TenantModule;
use App\Services\Modules\Exceptions\HasDependentsException;
use App\Services\Modules\Exceptions\MissingDependenciesException;
use App\Services\Modules\Exceptions\SectorDoesNotAllowException;
use App\Services\Modules\Exceptions\TenantExcludedException;
use App\Services\Modules\ModuleStateService;
use App\Support\Modules\ModuleRegistry;
use Illuminate\Console\Command;

/**
 * Turn a single module ON for a single tenant, idempotently.
 *
 * This is the operational counterpart to the `sector_exempt` per-tenant
 * feature-gating primitive (see Settings::isModuleEnabled()): it lets a
 * superadmin install a module for ONE tenant without touching any shared
 * sector, and without re-running it being harmful — ModuleStateService::
 * setInstalled() upserts the tenant_module pivot and re-mirrors app_settings,
 * so repeated runs converge on the same state.
 *
 * NOTE on tenant-LOCKED modules (`only_tenants` in config/modules.php — today
 * `ncda_business_directory`, `availability_networks` and `medicines`): they are
 * NOT the `sector_exempt` case. ModuleStateService::guardSectorAllowsModule()
 * throws SectorDoesNotAllowException when the target tenant is not on the
 * module's allowlist, so this command refuses the install with a clear message
 * (handled below) rather than an unhandled stack trace. Installing one of them
 * for its allowlisted tenant works normally.
 *
 * The install refusal deliberately OUTRANKS the idempotent "No change" path: a
 * non-allowlisted tenant can hold a leftover `tenant_module.is_installed = 1`
 * row (prod: 002 / api / sagarmatha / namf for `medicines` and
 * `availability_networks`) while the runtime gate has the module hard-off, so
 * "already installed, exit 0" would be an actively false report. Uninstall is
 * untouched — `--off` must keep working for a locked module on a non-allowlisted
 * tenant, since that is exactly how the stale row gets cleaned up.
 *
 * NOTE on tenant-EXCLUDED modules (`exclude_tenants` — today `business_directory`
 * denylists `ncda`, which runs the `ncda_business_directory` fork instead): the
 * mirror image of the above. ModuleStateService::guardTenantNotExcluded() refuses
 * the install with TenantExcludedException, surfaced here as a one-line error.
 * `--off` still works, and is how NCDA's leftover legacy install row is cleared.
 *
 * Usage:
 *   php artisan module:enable-for-tenant medicines ncda
 *   php artisan module:enable-for-tenant medicines 42
 *   php artisan module:enable-for-tenant medicines ncda --off
 */
class ModuleEnableForTenantCommand extends Command
{
    protected $signature = 'module:enable-for-tenant
        {module : Module key from config/modules.php (e.g. availability_networks)}
        {tenant : Tenant slug or numeric id}
        {--off : Uninstall (disable) instead of enable}';

    protected $description = 'Install (or --off uninstall) a single module for a single tenant. Idempotent — safe to re-run.';

    public function handle(ModuleStateService $service): int
    {
        $moduleKey = (string) $this->argument('module');
        $tenantRef = (string) $this->argument('tenant');
        $enable = ! (bool) $this->option('off');

        if (ModuleRegistry::get($moduleKey) === null) {
            $this->error("Unknown module key: {$moduleKey}");

            return self::FAILURE;
        }

        $tenant = $this->resolveTenant($tenantRef);
        if ($tenant === null) {
            $this->error("No tenant found for '{$tenantRef}' (tried slug then id).");

            return self::FAILURE;
        }

        $already = TenantModule::query()
            ->where('tenant_id', $tenant->id)
            ->where('module_key', $moduleKey)
            ->value('is_installed');

        // The idempotent "nothing to do" short-circuit — but NOT for an install
        // of a tenant-LOCKED module onto a non-allowlisted tenant.
        //
        // Why the carve-out: `tenant_module.is_installed = 1` does NOT imply the
        // module is reachable. Settings::isModuleEnabled() hard-disables an
        // only_tenants module for every tenant outside its allowlist regardless of
        // install state, so such a pivot row is STALE — and in production four
        // non-ncda tenants (002 / api / sagarmatha / namf) carry exactly that row
        // for `medicines` and `availability_networks`. Reporting "No change —
        // already installed" + exit 0 there would tell the operator the precise
        // opposite of the truth (the module is off, permanently). Fall through to
        // the refusal below instead, which names the lock, flags the stale row and
        // exits non-zero.
        //
        // The same carve-out covers the INVERSE lock (`exclude_tenants`): NCDA
        // carries `business_directory` installed = 1 today, and that row is what
        // this change exists to make un-recreatable. Short-circuiting on it would
        // answer "already installed, nothing to do" for an install the service now
        // refuses outright — so fall through to the refusal, which names the
        // denylist and points at `--off`.
        $lockedOut = $enable && $this->isInstallForbidden($moduleKey, $tenant);

        if (! $lockedOut && (bool) $already === $enable && $already !== null) {
            $this->info(sprintf(
                "No change — '%s' is already %s for tenant '%s'.",
                $moduleKey,
                $enable ? 'installed' : 'uninstalled',
                $tenant->slug ?? $tenant->id,
            ));

            return self::SUCCESS;
        }

        // ModuleStateService guards every transition and communicates refusals by
        // throwing. Operators run this command from a shell, so surface each
        // refusal as a one-line error + non-zero exit instead of a stack trace.
        try {
            $service->setInstalled($tenant, $moduleKey, $enable);
        } catch (TenantExcludedException $e) {
            // The INVERSE lock (`exclude_tenants`, e.g. business_directory ⇎ ncda).
            // Same operator ergonomics as the only_tenants refusal below: name the
            // rule, name the tenant, exit non-zero — never a stack trace.
            $this->error(sprintf("Refused: '%s' excludes this tenant (exclude_tenants) in config/modules.php.", $moduleKey));
            $this->line(sprintf(
                "Excluded tenant(s): %s. Tenant '%s' is on that denylist and can never install this module.",
                implode(', ', ModuleRegistry::get($moduleKey)?->excludeTenants ?? []),
                $tenant->slug ?? $tenant->id,
            ));

            if ((bool) $already === true) {
                $this->warn(sprintf(
                    "LEFTOVER ROW: tenant_module still says '%s' is installed for '%s'. Remove it with:",
                    $moduleKey,
                    $tenant->slug ?? $tenant->id,
                ));
                $this->line(sprintf(
                    '  php artisan module:enable-for-tenant %s %s --off',
                    $moduleKey,
                    $tenant->slug ?? $tenant->id,
                ));
            }

            return self::FAILURE;
        } catch (SectorDoesNotAllowException $e) {
            $onlyTenants = ModuleRegistry::get($moduleKey)?->onlyTenants ?? [];

            if ($onlyTenants !== []) {
                $this->error(sprintf("Refused: '%s' is tenant-locked (only_tenants) in config/modules.php.", $moduleKey));
                $this->line(sprintf(
                    "Allowed tenant(s): %s. Tenant '%s' is not on that allowlist and can never install this module.",
                    implode(', ', $onlyTenants),
                    $tenant->slug ?? $tenant->id,
                ));

                // The prod shape: the pivot row already claims installed=1 while the
                // runtime gate has the module hard-off. Say so explicitly and hand
                // the operator the one command that cleans it up.
                if ((bool) $already === true) {
                    $this->warn(sprintf(
                        "STALE ROW: tenant_module still says '%s' is installed for '%s', but the module is hard-disabled at runtime (Settings::isModuleEnabled() is false off-allowlist), so nothing it provides is reachable.",
                        $moduleKey,
                        $tenant->slug ?? $tenant->id,
                    ));
                    $this->line(sprintf(
                        'Clear the stale row with:  php artisan module:enable-for-tenant %s %s --off',
                        $moduleKey,
                        $tenant->slug ?? $tenant->id,
                    ));
                }
            } else {
                $this->error($e->getMessage()." Attach the module to the tenant's sector first (Superadmin → Sectors).");
            }

            return self::FAILURE;
        } catch (MissingDependenciesException $e) {
            $this->error($e->getMessage().' Install the missing module(s) for this tenant first.');

            return self::FAILURE;
        } catch (HasDependentsException $e) {
            $this->error($e->getMessage().' Uninstall the dependent module(s) for this tenant first.');

            return self::FAILURE;
        }

        $this->info(sprintf(
            "%s '%s' for tenant '%s' (id %s).",
            $enable ? 'Installed' : 'Uninstalled',
            $moduleKey,
            $tenant->slug ?? $tenant->id,
            $tenant->id,
        ));

        return self::SUCCESS;
    }

    /**
     * True when ModuleStateService will refuse to INSTALL $moduleKey for $tenant no
     * matter what `tenant_module` currently says — either of the two manifest locks:
     *
     *  - `only_tenants` (allowlist) and this tenant is not on it — guardSectorAllows
     *    Module() throws, and Settings::isModuleEnabled() reports the module disabled
     *    regardless of install state (so an existing row is STALE / unreachable).
     *  - `exclude_tenants` (denylist) and this tenant IS on it — guardTenantNot
     *    Excluded() throws. Here an existing row is still live at runtime, so it is a
     *    LEFTOVER to be cleaned with `--off`, not a stale no-op.
     *
     * Either way an install must not be reported as "no change".
     */
    private function isInstallForbidden(string $moduleKey, Tenant $tenant): bool
    {
        $module = ModuleRegistry::get($moduleKey);

        $onlyTenants = $module?->onlyTenants ?? [];
        $lockedOut = $onlyTenants !== [] && ! in_array($tenant->slug, $onlyTenants, true);

        return $lockedOut || $module?->excludesTenant($tenant->slug) === true;
    }

    private function resolveTenant(string $ref): ?Tenant
    {
        $bySlug = Tenant::query()->where('slug', $ref)->first();
        if ($bySlug !== null) {
            return $bySlug;
        }

        if (ctype_digit($ref)) {
            return Tenant::query()->whereKey($ref)->first();
        }

        return null;
    }
}
