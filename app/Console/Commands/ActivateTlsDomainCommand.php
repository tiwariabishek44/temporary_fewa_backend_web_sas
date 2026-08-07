<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\Domain;
use Illuminate\Console\Command;

/**
 * Flips a custom domain's ssl_status to 'active' once its TLS certificate and
 * nginx vhost are live on the host. An active ssl_status is the final gate that
 * lets a verified domain become the canonical (primary) host — see
 * Domain::isCanonicalEligible() and the RedirectToCanonicalDomain middleware.
 *
 * Called at the end of deploy/custom-domain/provision-tls.sh via
 * `docker exec fewaoms-app php artisan domains:activate-tls <domain>`.
 *
 * Guard rails:
 *   - The domain row must exist and be is_verified=true. We never activate TLS
 *     for a domain whose ownership was not proven, even if a cert somehow exists.
 *   - Idempotent: re-running on an already-active domain is a no-op success.
 *
 * Domains are CENTRAL-DB resources (Domain model pins the central connection),
 * so this runs without tenant context.
 */
class ActivateTlsDomainCommand extends Command
{
    protected $signature = 'domains:activate-tls {domain : The custom domain hostname to mark TLS-active}';

    protected $description = 'Mark a verified custom domain as TLS-active (makes it canonical-eligible). Idempotent.';

    public function handle(): int
    {
        $hostname = mb_strtolower(trim((string) $this->argument('domain')));

        $domain = Domain::query()->where('domain', $hostname)->first();

        if ($domain === null) {
            $this->error("Domain [{$hostname}] not found.");

            return self::FAILURE;
        }

        if (! $domain->is_verified) {
            $this->error("Domain [{$hostname}] is not verified; refusing to activate TLS.");

            return self::FAILURE;
        }

        if ($domain->ssl_status === 'active') {
            $this->info("Domain [{$hostname}] is already TLS-active.");

            return self::SUCCESS;
        }

        $domain->forceFill(['ssl_status' => 'active'])->save();

        $this->info("Domain [{$hostname}] marked TLS-active.");

        return self::SUCCESS;
    }
}
