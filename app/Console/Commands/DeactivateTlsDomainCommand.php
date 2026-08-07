<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\Domain;
use Illuminate\Console\Command;

/**
 * Rollback companion to domains:activate-tls. Reverts a custom domain's
 * ssl_status to 'pending', which strips its canonical eligibility (so traffic
 * stops being redirected to it) without deleting the domain row or its DNS
 * verification. Use when a cert/vhost is removed or a domain is being retired.
 *
 * Idempotent on the flag, but FAILS for an unknown domain so an operator running
 * it by hand gets a clear signal rather than a silent no-op.
 *
 * Domains are CENTRAL-DB resources (central connection), so no tenant context.
 */
class DeactivateTlsDomainCommand extends Command
{
    protected $signature = 'domains:deactivate-tls {domain : The custom domain hostname to mark TLS-inactive}';

    protected $description = 'Revert a custom domain ssl_status to pending (removes canonical eligibility). Rollback.';

    public function handle(): int
    {
        $hostname = mb_strtolower(trim((string) $this->argument('domain')));

        $domain = Domain::query()->where('domain', $hostname)->first();

        if ($domain === null) {
            $this->error("Domain [{$hostname}] not found.");

            return self::FAILURE;
        }

        if ($domain->ssl_status !== 'pending') {
            $domain->forceFill(['ssl_status' => 'pending'])->save();
        }

        $this->info("Domain [{$hostname}] marked TLS-inactive (ssl_status=pending).");

        return self::SUCCESS;
    }
}
