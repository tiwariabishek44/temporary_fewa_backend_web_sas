<?php

namespace App\Console\Commands;

use App\Models\Tenant;
use App\Services\Medicines\Imports\DimsImporter;
use App\Services\Medicines\Imports\DimsImportReport;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Imports the DIMS Nepal clinical drug reference into the medicines catalog.
 *
 * ── --tenant is REQUIRED, and that is not a formality ──
 *
 * The catalog (generics, therapeutics, systemics, indications, pregnancy_categories,
 * companies) exists ONLY in the tenant schema. There is no central counterpart.
 * Production runs artisan with DB_DATABASE=fewaoms_central, so without tenant context
 * this command would target the CENTRAL database, where none of those tables exist.
 *
 *   php artisan medicines:import-dims --tenant=rolpali        # import / refresh one tenant
 *   php artisan medicines:import-dims --tenant=all            # every tenant
 *   php artisan medicines:import-dims --tenant=rolpali --dry-run
 *   php artisan medicines:import-dims --tenant=rolpali --fresh          # wipe first; refuses if any brand exists
 *   php artisan medicines:import-dims --tenant=rolpali --force-clinical # let DIMS overwrite curated clinical text
 *
 * ── What a re-run does and does NOT preserve ──
 *
 * Re-running is safe for CURATION, which is the guarantee that matters on production:
 *
 *   PRESERVED  the two pivots are additive — an admin-reassigned primary therapeutic,
 *              a hand-added generic->class link, and a hand-curated contra-indication
 *              row all survive; nothing is ever pruned.
 *   PRESERVED  the seven clinical columns the admin GenericForm exposes (adult_dose,
 *              child_dose, renal_dose, side_effects, precautions, administration,
 *              mode_of_action). A non-empty value that differs from DIMS is kept and
 *              NAMED in the report. --force-clinical makes DIMS win instead, and names
 *              every column it overwrites.
 *   REFRESHED  everything else DIMS owns and the admin cannot edit: general_dose,
 *              interactions, indication_text, contra_indication_text, pregnancy grade,
 *              plus names/slugs/sort orders. These are overwritten from DIMS.
 *
 * Rows are upserted on a natural key, never on the DIMS id (those are not stable
 * across exports). So a second run with the same payload is a genuine no-op.
 *
 * Brands (`brands.json`, 9,471 rows) are deliberately NOT imported — they are
 * contributed by members. Companies land as catalog records only.
 */
class ImportDimsCommand extends Command
{
    protected $signature = 'medicines:import-dims
        {--tenant= : REQUIRED. Tenant slug (or id), or "all". The catalog lives in the TENANT db.}
        {--path= : Directory holding the DIMS JSON (defaults to database/seeders/data/dims)}
        {--dry-run : Roll the import back and only report what would change}
        {--fresh : Empty the reference tables first. Refuses if any brand exists.}
        {--force-clinical : Let DIMS overwrite curated clinical columns instead of preserving them}';

    protected $description = 'Import the DIMS clinical drug reference into a tenant (generics, classes, indications, pregnancy grades, companies)';

    public function handle(DimsImporter $importer): int
    {
        $tenantOption = trim((string) $this->option('tenant'));

        if ($tenantOption === '') {
            $this->error('--tenant is required.');
            $this->newLine();
            $this->line('The DIMS catalog (generics, therapeutics, pregnancy_categories, …) exists ONLY in the');
            $this->line('TENANT schema — there is no central counterpart.');
            $this->line('Production runs artisan with DB_DATABASE=fewaoms_central, so without --tenant this');
            $this->line('command would target the CENTRAL database and die on SQLSTATE[42S02] partway through.');
            $this->newLine();
            $this->line('  php artisan medicines:import-dims --tenant=<slug>');
            $this->line('  php artisan medicines:import-dims --tenant=all');

            return self::FAILURE;
        }

        $path = DimsImporter::resolveDataPath($this->option('path'));

        if ($path === null) {
            $this->error('DIMS data not found.');
            $this->line('Looked in: --path, database/seeders/data/dims, ../dims-data, dims-data');
            $this->line('The importer needs generics.json et al. On production the payload must ship');
            $this->line('inside the repo at database/seeders/data/dims/.');

            return self::FAILURE;
        }

        $tenants = $this->resolveTenants($tenantOption);

        if ($tenants->isEmpty()) {
            $this->error("No tenant matched '{$tenantOption}'. Pass a tenant slug, a tenant id, or \"all\".");

            return self::FAILURE;
        }

        $dryRun = (bool) $this->option('dry-run');
        $fresh = (bool) $this->option('fresh');
        $forceClinical = (bool) $this->option('force-clinical');

        $this->line("Source: {$path}");
        $this->line('Tenants: ' . $tenants->pluck('slug')->implode(', '));

        if ($dryRun) {
            $this->warn('DRY RUN — everything is rolled back at the end.');
        }

        if ($forceClinical) {
            $this->warn('--force-clinical — DIMS will OVERWRITE admin-edited clinical columns. Every overwrite is listed below.');
        }

        if ($fresh && ! $dryRun && ! $this->confirmFresh()) {
            return self::FAILURE;
        }

        $failed = 0;

        foreach ($tenants as $tenant) {
            $this->newLine();
            $this->info("── {$tenant->slug} ──");

            if (! $this->runForTenant($importer, $tenant, $path, $dryRun, $fresh, $forceClinical)) {
                $failed++;
            }
        }

        $this->newLine();

        if ($failed > 0) {
            $this->error("{$failed} of {$tenants->count()} tenant(s) failed.");

            return self::FAILURE;
        }

        $this->info($dryRun ? 'Dry run complete — nothing was written.' : 'DIMS import complete.');

        return self::SUCCESS;
    }

    /**
     * One tenant, inside its own tenancy context. A failure is reported and the
     * sweep continues — one broken tenant must not abort the other 27.
     */
    private function runForTenant(
        DimsImporter $importer,
        Tenant $tenant,
        string $path,
        bool $dryRun,
        bool $fresh,
        bool $forceClinical,
    ): bool {
        // In production tenancy()->initialize swaps the connection to the tenant DB.
        // In the test env the mysql connection ALREADY points at the tenant DB (per
        // phpunit.xml DB_DATABASE) and the test wraps it in a transaction — re-
        // initializing would open a fresh PDO outside that transaction and deadlock
        // on the first write. Same carve-out as AccountingBackfillMembershipIncome.
        $skipSwitch = $this->getLaravel()->environment('testing');
        $needsSwitch = ! $skipSwitch
            && (! tenancy()->initialized || tenant()?->getTenantKey() !== $tenant->getTenantKey());

        if ($needsSwitch) {
            tenancy()->initialize($tenant);
        }

        try {
            // DimsImporter::run() asserts the catalog tables exist on the current
            // connection before it writes anything, so a tenant that has not been
            // migrated — or a connection that is somehow still central — fails here
            // with a named error rather than a raw 42S02 halfway through.
            $report = $importer->run($path, $dryRun, $fresh, $forceClinical);
            $definitions = $this->importDefinitions($dryRun);
        } catch (\Throwable $e) {
            $this->error("  {$tenant->slug}: " . $e->getMessage());

            return false;
        } finally {
            if ($needsSwitch) {
                tenancy()->end();
            }
        }

        $this->renderReport($report, $definitions);

        return true;
    }

    /**
     * @param  array{created:int,updated:int,total:int}|null  $definitions
     */
    private function renderReport(DimsImportReport $report, ?array $definitions): void
    {
        $rows = array_map(
            fn (array $r) => [
                $r['table'], $r['created'], $r['updated'], $r['unchanged'],
                $r['preserved'] ?: '', $r['overwritten'] ?: '', $r['total'],
            ],
            $report->rows(),
        );

        if ($definitions !== null) {
            $rows[] = [
                'definitions',
                $definitions['created'],
                $definitions['updated'],
                $definitions['total'] - $definitions['created'] - $definitions['updated'],
                '', '',
                $definitions['total'],
            ];
        }

        $this->newLine();
        $this->table(
            ['Table', 'Created', 'Updated', 'Unchanged', 'Kept', 'Overwritten', 'Total'],
            $rows,
        );

        if ($definitions === null) {
            $this->line('  (definitions: skipped — DefinitionImportService not present in this build)');
        }

        $kept = $report->preservedFor('generics');

        if ($kept > 0) {
            $this->line("  Kept = {$kept} admin-edited clinical column(s) DIMS wanted to change. Each is named below.");
        }

        $warnings = $report->warnings();

        if ($warnings !== []) {
            $this->newLine();
            $this->warn(count($warnings) . ' warning(s):');

            foreach ($warnings as $warning) {
                $this->line('  - ' . $warning);
            }
        }
    }

    /** @return Collection<int,Tenant> */
    private function resolveTenants(string $option): Collection
    {
        if (strtolower($option) === 'all') {
            return Tenant::query()->orderBy('slug')->get();
        }

        // Grouped explicitly: Tenant soft-deletes, and an ungrouped orWhere alongside
        // the `deleted_at is null` scope is one refactor away from matching a deleted
        // tenant by slug.
        return Tenant::query()
            ->where(function ($query) use ($option) {
                $query->where('slug', $option)->orWhere('id', $option);
            })
            ->get();
    }

    /**
     * The definitions/terminology step belongs to Track B, which owns
     * `DefinitionImportService` (idempotent, keyed on (group, name), and reading
     * terminology.json through its own TerminologySource). Rather than duplicate
     * that logic — and get the composite key wrong — this calls it.
     *
     * The class only exists once the two branches integrate, so the call is
     * guarded: it no-ops here and becomes live at integration with no follow-up
     * edit. Returns null when the service is absent.
     *
     * @return array{created:int,updated:int,total:int}|null
     */
    private function importDefinitions(bool $dryRun): ?array
    {
        /** @var class-string $service */
        $service = 'App\Services\Medicines\DefinitionImportService';

        if (! class_exists($service)) {
            return null;
        }

        // DimsImporter manages its own transaction; this step needs its own so
        // --dry-run stays a true no-op here too.
        DB::beginTransaction();

        try {
            $result = app($service)->import();

            if ($dryRun) {
                DB::rollBack();
            } else {
                DB::commit();
            }
        } catch (\Throwable $e) {
            DB::rollBack();

            throw $e;
        }

        $r = is_array($result) ? $result : (array) $result;

        return [
            'created' => (int) ($r['created'] ?? 0),
            'updated' => (int) ($r['updated'] ?? 0),
            'total'   => (int) ($r['total'] ?? 0),
        ];
    }

    private function confirmFresh(): bool
    {
        if ($this->option('no-interaction')) {
            return true;
        }

        return $this->confirm('--fresh EMPTIES the reference catalog (generics, classes, indications, companies). Continue?', false);
    }
}
