<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\Domain;
use Illuminate\Console\Command;

/**
 * Emits JSON of custom domains that are DNS-verified but do NOT yet have an
 * active TLS certificate. Consumed by the host-side poller (tls-watch.sh) which
 * runs provision-tls.sh for each entry.
 *
 * Selection rules (custom hostnames only):
 *   - is_verified = true                  (ownership/pointing proven)
 *   - ssl_status != 'active'              (cert not provisioned yet)
 *   - domain contains a dot               (a real FQDN, not a bare *.fewaoms.com
 *                                          subdomain which is covered by the
 *                                          wildcard cert and seeded ssl=active)
 *   - sub_org_id IS NULL                  (nested sub-org hosts, e.g.
 *                                          ktm.acme.fewaoms.com, are a SEPARATE
 *                                          per-tenant wildcard/DNS-01 pipeline —
 *                                          see suborgs:list-pending-wildcard-tls.
 *                                          Without this guard, this HTTP-01
 *                                          poller would race the wildcard by
 *                                          issuing a redundant per-FQDN cert for
 *                                          a suborg host. SubOrgObserver already
 *                                          writes suborg domains rows straight
 *                                          to ssl_status='active', so in
 *                                          practice they're never 'pending' —
 *                                          this filter is defense in depth.)
 *
 * Domains live in the CENTRAL database; the Domain model is pinned to the
 * central connection (Stancl CentralConnection trait), so this runs WITHOUT
 * tenant context and sees every tenant's domains.
 *
 * Read-only. Output is a JSON array: [{"domain": "...", "tenant_id": "..."}].
 */
class ListPendingTlsDomainsCommand extends Command
{
    protected $signature = 'domains:list-pending-tls';

    protected $description = 'Output JSON of verified custom domains awaiting TLS provisioning (ssl_status != active).';

    public function handle(): int
    {
        $rows = Domain::query()
            ->where('is_verified', true)
            ->where('ssl_status', '!=', 'active')
            ->where('domain', 'like', '%.%')
            ->whereNull('sub_org_id')
            ->orderBy('domain')
            ->get(['domain', 'tenant_id'])
            ->map(fn (Domain $d): array => [
                'domain' => (string) $d->domain,
                'tenant_id' => (string) $d->tenant_id,
            ])
            ->values()
            ->all();

        $this->line(json_encode($rows, JSON_UNESCAPED_SLASHES));

        return self::SUCCESS;
    }
}
