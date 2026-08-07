<?php

namespace App\Console\Commands;

use App\Jobs\ExportTenantJob;
use App\Models\ImpersonationLog;
use App\Models\Tenant;
use App\Models\TenantExport;
use App\Services\Tenancy\TenantExportService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;

class PurgeExpiredTenants extends Command
{
    protected $signature = 'tenants:purge-expired
        {--dry-run : List the tenants that would be purged without making changes}
        {--force : Skip the confirmation prompt}
        {--skip-export : Do not generate a final export bundle before purging}';

    protected $description = 'Hard-delete tenants whose retention period has elapsed (status=pending_deletion AND deletion_scheduled_at <= now). Generates a final export bundle by default.';

    public function handle(TenantExportService $exportService): int
    {
        $candidates = Tenant::on('central')
            ->where('status', 'pending_deletion')
            ->whereNotNull('deletion_scheduled_at')
            ->where('deletion_scheduled_at', '<=', now())
            ->get();

        if ($candidates->isEmpty()) {
            $this->info('No tenants are due for purging.');
            return self::SUCCESS;
        }

        $this->table(
            ['ID', 'Name', 'Status', 'Scheduled at'],
            $candidates->map(fn ($t) => [$t->id, $t->name, $t->status, optional($t->deletion_scheduled_at)->toDateTimeString()])->all(),
        );

        if ($this->option('dry-run')) {
            $this->info('Dry run. No changes made.');
            return self::SUCCESS;
        }

        if (! $this->option('force') && ! $this->confirm('Permanently purge these tenants? This drops their database and removes their storage files.', false)) {
            $this->warn('Aborted.');
            return self::FAILURE;
        }

        $skipExport = $this->option('skip-export');

        foreach ($candidates as $tenant) {
            $this->line("→ Purging {$tenant->id} ({$tenant->name})");

            try {
                $databaseExists = $tenant->database()->manager()->databaseExists($tenant->database()->getName());

                if (! $skipExport && $databaseExists) {
                    $this->generateFinalExport($tenant, $exportService);
                } elseif (! $databaseExists) {
                    $this->warn('  - Tenant database no longer exists; skipping export.');
                }

                $this->dropTenantStorage($tenant);

                if ($databaseExists) {
                    $this->dropTenantDatabase($tenant);
                }

                $this->forgetCentralRecords($tenant);
                $this->forgetTenantRecord($tenant);

                $this->info("  ✓ Purged {$tenant->id}.");
            } catch (\Throwable $e) {
                $this->error("  ✗ Failed to purge {$tenant->id}: {$e->getMessage()}");
            }
        }

        return self::SUCCESS;
    }

    private function generateFinalExport(Tenant $tenant, TenantExportService $exportService): void
    {
        $this->line('  - Generating final export…');

        $export = TenantExport::create([
            'tenant_id' => $tenant->getKey(),
            'requested_by' => null,
            'reason' => 'Pre-purge auto-export',
            'status' => TenantExport::STATUS_PENDING,
            'storage_disk' => 'tenant_exports',
        ]);

        // Run synchronously so the dump lives on disk before we drop the DB.
        try {
            $exportService->run($export);
            $this->line("    saved at {$export->storage_path}");
        } catch (\Throwable $e) {
            // Bubble up so the purge aborts and the operator can investigate.
            throw new \RuntimeException('Final export failed: ' . $e->getMessage(), 0, $e);
        }
    }

    private function dropTenantStorage(Tenant $tenant): void
    {
        $base = base_path('storage/' . config('tenancy.filesystem.suffix_base', 'tenant') . $tenant->id);
        if (is_dir($base)) {
            File::deleteDirectory($base);
            $this->line('  - Removed tenant storage directory.');
        }
    }

    private function dropTenantDatabase(Tenant $tenant): void
    {
        $manager = $tenant->database()->manager();
        if ($manager->databaseExists($tenant->database()->getName())) {
            $manager->deleteDatabase($tenant);
            $this->line('  - Dropped tenant database.');
        }
    }

    /**
     * Wipe central rows that reference the tenant via RESTRICT foreign keys.
     * Cascade-style FKs (subscriptions, invoices, payments, usage, domains)
     * clean themselves up when the tenant is force-deleted.
     */
    private function forgetCentralRecords(Tenant $tenant): void
    {
        // Tenant exports — drop the bundle files too, they're no longer
        // reachable once the tenant id is gone.
        $exports = TenantExport::on('central')->where('tenant_id', $tenant->getKey())->get();
        foreach ($exports as $export) {
            if ($export->storage_path !== null) {
                Storage::disk($export->storage_disk)->delete($export->storage_path);
            }
        }
        TenantExport::on('central')->where('tenant_id', $tenant->getKey())->delete();

        // Impersonation logs — kept for audit until tenant purge.
        ImpersonationLog::on('central')->where('tenant_id', $tenant->getKey())->forceDelete();

        $this->line('  - Wiped dependent central rows (exports, impersonation logs).');
    }

    private function forgetTenantRecord(Tenant $tenant): void
    {
        // Drop domains explicitly (FK is cascade but this also keeps the
        // listener pipeline simpler).
        $tenant->domains()->delete();

        // We've already dropped the tenant database ourselves above. Calling
        // $tenant->delete() / forceDelete() would fire stancl's
        // `DeleteDatabase` listener, which throws when the database is gone.
        // Bypass Eloquent events with a direct DB delete.
        DB::connection('central')->table('tenants')->where('id', $tenant->getKey())->delete();
    }
}
