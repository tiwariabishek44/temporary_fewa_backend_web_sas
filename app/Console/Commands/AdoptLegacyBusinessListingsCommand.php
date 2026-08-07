<?php

namespace App\Console\Commands;

use App\Models\BusinessListing;
use App\Models\NcdaBusinessListing;
use App\Models\Tenant;
use App\Services\NcdaBusinessDirectory\LegacyListingAdopter;
use App\Support\Settings\Settings;
use Illuminate\Console\Command;

/**
 * Copy legacy `business_listings` rows into `ncda_business_listings` for every
 * tenant that runs the NCDA fork of the business directory.
 *
 * ## Why a command and not a migration
 *
 * A tenant migration runs automatically on every deploy. This touches live
 * member data, so it must be a DELIBERATE, separately-approved act — run it
 * when the owner says so, not as a side effect of shipping code. `--dry-run`
 * prints exactly what would change and writes nothing.
 *
 * ## Why it is needed
 *
 * NCDA had BOTH directory modules installed for months. Members who applied
 * through the legacy surface have their listing in `business_listings`, while
 * the NCDA app and the NCDA public directory read `ncda_business_listings`
 * only. Those members are invisible to both: the app reports "not applied"
 * (even for an approved listing) and the directory never lists their business.
 * See App\Services\NcdaBusinessDirectory\LegacyListingAdopter.
 *
 * ## Safety
 *
 * - **Idempotent.** A user who already owns a fork row is skipped. Re-running
 *   is a no-op; it can never create a second listing for the same member
 *   (`unique(user_id)`).
 * - **Additive / non-destructive.** Legacy rows are never modified or deleted.
 *   Every adopted row is a COPY. Rollback = delete the fork rows this created;
 *   the legacy originals are still intact underneath.
 * - **Scoped.** Only tenants with the `ncda_business_directory` module enabled
 *   are touched. The ~12 tenants on the legacy module are skipped entirely —
 *   for them the legacy table is the live one and copying would be nonsense.
 */
class AdoptLegacyBusinessListingsCommand extends Command
{
    protected $signature = 'ncda:adopt-legacy-listings
                            {--tenant= : Restrict to a single tenant id}
                            {--dry-run : Report what would be adopted, write nothing}';

    protected $description = 'Copy legacy business_listings rows into ncda_business_listings for fork tenants (idempotent, additive)';

    public function handle(): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $only = $this->option('tenant');

        $tenants = Tenant::query()
            ->when($only, fn ($q) => $q->where('id', $only))
            ->get();

        if ($tenants->isEmpty()) {
            $this->error('No tenants matched.');

            return self::FAILURE;
        }

        $grandTotal = 0;

        foreach ($tenants as $tenant) {
            $tenant->run(function () use ($tenant, $dryRun, &$grandTotal): void {
                if (! Settings::isModuleEnabled('ncda_business_directory')) {
                    return;
                }

                // Users who own a legacy row but no fork row — exactly the set
                // that is invisible to the NCDA app and directory today.
                $forkUserIds = NcdaBusinessListing::query()->pluck('user_id');

                $orphans = BusinessListing::query()
                    ->with('category')
                    ->whereNotIn('user_id', $forkUserIds)
                    ->get();

                if ($orphans->isEmpty()) {
                    $this->line("  {$tenant->id}: nothing to adopt.");

                    return;
                }

                $this->info("  {$tenant->id}: {$orphans->count()} legacy listing(s) with no fork row.");

                foreach ($orphans as $legacy) {
                    $this->line(sprintf(
                        '    [%s] user=%d  %s  (status=%s)',
                        $dryRun ? 'DRY' : 'ADOPT',
                        $legacy->user_id,
                        $legacy->business_name,
                        $legacy->status,
                    ));

                    if (! $dryRun) {
                        LegacyListingAdopter::adopt($legacy);
                    }

                    $grandTotal++;
                }
            });
        }

        $this->newLine();
        $this->info($dryRun
            ? "DRY RUN — {$grandTotal} listing(s) would be adopted. Nothing was written."
            : "Adopted {$grandTotal} listing(s). Legacy rows left intact."
        );

        return self::SUCCESS;
    }
}
