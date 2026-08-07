<?php

namespace App\Console\Commands;

use App\Models\Payment;
use App\Models\Tenant;
use App\Services\Accounting\MirrorMembershipPaymentService;
use Illuminate\Console\Command;

/**
 * One-shot backfill command: iterates succeeded Payments without a mirror
 * and creates them. Idempotent (the unique index makes re-runs safe).
 *
 * Usage:
 *   php artisan accounting:backfill-membership-income --tenant=ncda
 *   php artisan accounting:backfill-membership-income --tenant=all
 *   php artisan accounting:backfill-membership-income --tenant=ncda --dry-run
 */
class AccountingBackfillMembershipIncome extends Command
{
    protected $signature = 'accounting:backfill-membership-income
        {--tenant= : Tenant slug or "all"}
        {--dry-run : Report counts without writing}';

    protected $description = 'Mirror succeeded membership Payments as Accounting income rows. Idempotent.';

    public function handle(MirrorMembershipPaymentService $service): int
    {
        $tenantOption = (string) $this->option('tenant');

        if ($tenantOption === '') {
            $this->error('--tenant is required (slug or "all").');

            return self::FAILURE;
        }

        $tenants = $this->resolveTenants($tenantOption);

        if ($tenants->isEmpty()) {
            $this->error('No tenant matched the provided slug.');

            return self::FAILURE;
        }

        $dryRun = (bool) $this->option('dry-run');
        $totalCreated = 0;
        $totalSkipped = 0;

        foreach ($tenants as $tenant) {
            $this->line("Tenant: {$tenant->slug}");

            // In production, tenancy()->initialize swaps the connection to
            // the tenant DB. In the test env the mysql connection already
            // points at the tenant DB (per phpunit.xml DB_DATABASE=lak_101)
            // and the test wraps it in a transaction — reconnecting via
            // tenancy() would open a fresh PDO outside that transaction and
            // immediately deadlock on every test write. Skip the switch in
            // testing.
            $skipSwitch = $this->getLaravel()->environment('testing');
            $needsTenancySwitch = ! $skipSwitch
                && (! tenancy()->initialized || tenant()?->getTenantKey() !== $tenant->getTenantKey());

            if ($needsTenancySwitch) {
                tenancy()->initialize($tenant);
            }

            try {
                $payments = Payment::query()
                    ->where('status', Payment::STATUS_SUCCEEDED)
                    ->whereDoesntHave('accountingMirror')
                    ->get();

                $created = 0;
                $skipped = 0;

                foreach ($payments as $payment) {
                    if ($dryRun) {
                        $created++;

                        continue;
                    }

                    $mirror = $service->mirror($payment);

                    if ($mirror === null) {
                        $skipped++;

                        continue;
                    }

                    $created++;
                }

                $this->line("  → {$created} ".($dryRun ? 'would-create' : 'created').", {$skipped} skipped");
                $totalCreated += $created;
                $totalSkipped += $skipped;
            } finally {
                if ($needsTenancySwitch) {
                    tenancy()->end();
                }
            }
        }

        $this->info(($dryRun ? '[DRY-RUN] ' : '')."Done. {$totalCreated} created, {$totalSkipped} skipped.");

        return self::SUCCESS;
    }

    private function resolveTenants(string $option): \Illuminate\Support\Collection
    {
        if (strtolower($option) === 'all') {
            return Tenant::query()->get();
        }

        return Tenant::query()->where('slug', $option)->get();
    }
}
