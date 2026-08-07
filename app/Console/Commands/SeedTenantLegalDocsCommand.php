<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\Tenant;
use App\Support\Legal\LegalTemplateRenderer;
use Illuminate\Console\Command;

/**
 * Backfills the superadmin-authored Privacy Policy + Terms & Conditions for
 * existing tenants (new tenants are seeded at provisioning by
 * ProvisionTenantJob's seed_legal_documents step).
 *
 * Idempotent — by default only empty bodies are written, so re-running never
 * clobbers content a superadmin has authored. Pass --force to re-seed every
 * tenant from the template, or --tenant=ID to scope to a single tenant.
 */
class SeedTenantLegalDocsCommand extends Command
{
    protected $signature = 'tenants:seed-legal-docs {--force : Overwrite authored bodies from the template} {--tenant= : Only seed this tenant id}';

    protected $description = 'Seed/backfill the superadmin Privacy Policy + Terms for tenants (name-dynamic, idempotent).';

    public function handle(): int
    {
        $force = (bool) $this->option('force');
        $tenantId = $this->option('tenant');

        $query = Tenant::query();
        if ($tenantId !== null && $tenantId !== '') {
            $query->whereKey($tenantId);
        }

        $tenants = $query->get();

        if ($tenants->isEmpty()) {
            $this->warn($tenantId !== null
                ? "No tenant found with id [{$tenantId}]."
                : 'No tenants found.');

            return self::SUCCESS;
        }

        $totalWritten = 0;
        $totalSkipped = 0;

        foreach ($tenants as $tenant) {
            $written = LegalTemplateRenderer::seedFor($tenant, $force);
            $skipped = array_values(array_diff(\App\Models\TenantLegalDocument::TYPES, $written));

            $totalWritten += count($written);
            $totalSkipped += count($skipped);

            $this->line(sprintf(
                '[%s] %s — wrote: %s; skipped: %s',
                $tenant->getKey(),
                (string) ($tenant->name ?? ''),
                $written !== [] ? implode(', ', $written) : '(none)',
                $skipped !== [] ? implode(', ', $skipped) : '(none)',
            ));
        }

        $this->info(sprintf(
            'Done. %d tenant(s) processed — %d document(s) written, %d skipped.',
            $tenants->count(),
            $totalWritten,
            $totalSkipped,
        ));

        return self::SUCCESS;
    }
}
