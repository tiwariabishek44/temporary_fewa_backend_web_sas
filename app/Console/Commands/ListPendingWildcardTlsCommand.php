<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\Domain;
use App\Models\Tenant;
use App\Models\TenantModule;
use Illuminate\Console\Command;

/**
 * Phase E (docs/superpowers/plans/2026-07-06-suborgs-phaseE-wildcard-tls.md
 * §4.1): emits JSON of tenants that are candidates for a per-tenant wildcard
 * TLS cert `*.<tenant>.<app.domain>`, covering their nested sub-org hosts
 * (`<suborg>.<tenant>.<app.domain>`). Consumed by the host-side poller
 * (`suborg-tls-watch.sh`, a separate task) which runs
 * `provision-suborg-wildcard-tls.sh <tenant-slug>` for each entry.
 *
 * A tenant is a candidate when BOTH:
 *   - the `suborgs` module is installed for it (`tenant_module` central
 *     pivot, the canonical install state — see ModuleStateService)
 *   - it has >= 1 live nested sub-org host: a central `domains` row with a
 *     non-null `sub_org_id` (SubOrgObserver::created() writes this row the
 *     moment a sub-org is created, and SubOrgObserver::deleted() removes it
 *     the moment the sub-org is deleted/soft-deleted, so this is always an
 *     accurate "has a routable nested host right now" check).
 *
 * This command deliberately does NOT try to determine whether a valid
 * wildcard cert already exists for a tenant — that check is cert-file
 * existence on the VPS host, done by the idempotent
 * `provision-suborg-wildcard-tls.sh` (skips re-issue if the cert is valid
 * >30d). The app's job is only "which tenants need a wildcard", mirroring
 * the `domains:list-pending-tls` / `tls-watch.sh` split for custom domains.
 *
 * Both `Tenant` and `Domain` are pinned to the CENTRAL connection (stancl's
 * CentralConnection trait) and `TenantModule` is hardcoded to `central`, so
 * this runs WITHOUT tenant context and sees every tenant. Read-only, safe
 * under cron.
 *
 * Output is a JSON array: [{"tenant": "acme", "wildcard": "*.acme.fewaoms.com"}].
 */
class ListPendingWildcardTlsCommand extends Command
{
    protected $signature = 'suborgs:list-pending-wildcard-tls';

    protected $description = 'Output JSON of tenants with the suborgs module enabled and >=1 live sub-org host, each needing a *.<tenant>.<app.domain> wildcard TLS cert.';

    public function handle(): int
    {
        $tenantIdsWithSuborgsEnabled = TenantModule::query()
            ->where('module_key', 'suborgs')
            ->where('is_installed', true)
            ->pluck('tenant_id');

        if ($tenantIdsWithSuborgsEnabled->isEmpty()) {
            $this->line('[]');

            return self::SUCCESS;
        }

        $tenantIdsWithLiveSubOrgHost = Domain::query()
            ->whereNotNull('sub_org_id')
            ->whereIn('tenant_id', $tenantIdsWithSuborgsEnabled)
            ->distinct()
            ->pluck('tenant_id');

        $base = (string) config('app.domain');

        $rows = Tenant::query()
            ->whereIn('id', $tenantIdsWithLiveSubOrgHost)
            ->orderBy('slug')
            ->get(['id', 'slug'])
            ->map(fn (Tenant $t): array => [
                'tenant' => (string) $t->slug,
                'wildcard' => "*.{$t->slug}.{$base}",
            ])
            ->values()
            ->all();

        $this->line(json_encode($rows, JSON_UNESCAPED_SLASHES));

        return self::SUCCESS;
    }
}
