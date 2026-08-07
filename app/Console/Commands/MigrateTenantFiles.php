<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\Tenant;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

class MigrateTenantFiles extends Command
{
    protected $signature = 'tenants:migrate-files
        {tenant : Tenant id or slug}
        {--dry-run : Preview the moves without touching the filesystem}
        {--backup : Copy storage/app/ to storage/app.backup-{timestamp}/ before moving}
        {--include-placeholders : Copy storage/app/public/placeholders into the tenant disk (default true)}';

    protected $description = 'Move existing storage/app/* files into the tenant-suffixed directory used by FilesystemTenancyBootstrapper.';

    public function handle(): int
    {
        $identifier = (string) $this->argument('tenant');
        $tenant = Tenant::query()->where('id', $identifier)->orWhere('slug', $identifier)->first();

        if (! $tenant) {
            $this->error("Tenant '{$identifier}' not found.");

            return self::FAILURE;
        }

        $suffixBase = (string) config('tenancy.filesystem.suffix_base', 'tenant');
        $suffix = $suffixBase . $tenant->id;
        $sourceRoot = storage_path('app');
        $targetRoot = storage_path($suffix . '/app');

        $this->info("Tenant: {$tenant->id} ({$tenant->slug})");
        $this->info("Source: {$sourceRoot}");
        $this->info("Target: {$targetRoot}");

        if (! File::isDirectory($sourceRoot)) {
            $this->warn("Source directory does not exist; nothing to migrate.");

            return self::SUCCESS;
        }

        $isDryRun = (bool) $this->option('dry-run');

        if ($this->option('backup') && ! $isDryRun) {
            $backup = storage_path('app.backup-' . now()->format('YmdHis'));
            $this->line("Backing up {$sourceRoot} -> {$backup}");
            File::copyDirectory($sourceRoot, $backup);
        }

        if (! $isDryRun) {
            File::ensureDirectoryExists($targetRoot . '/private');
            File::ensureDirectoryExists($targetRoot . '/public');

            // Laravel uses storage_path('framework/{cache,sessions,views}') for
            // its own runtime artifacts (facade cache, blade cache, file
            // sessions). Once stancl suffixes storage_path(), these dirs must
            // exist per-tenant or the framework crashes on the first write
            // (e.g. AliasLoader writing facade cache during a Livewire upload).
            $frameworkRoot = storage_path($suffix . '/framework');
            File::ensureDirectoryExists($frameworkRoot . '/cache/data');
            File::ensureDirectoryExists($frameworkRoot . '/sessions');
            File::ensureDirectoryExists($frameworkRoot . '/views');
            File::ensureDirectoryExists($frameworkRoot . '/testing');
        }

        $moved = 0;
        $skipped = 0;
        foreach (['private', 'public'] as $bucket) {
            $bucketSource = $sourceRoot . '/' . $bucket;
            if (! File::isDirectory($bucketSource)) {
                continue;
            }

            foreach (File::directories($bucketSource) as $dir) {
                $name = basename($dir);
                $target = $targetRoot . '/' . $bucket . '/' . $name;

                if (File::exists($target)) {
                    $this->warn("SKIP exists: {$target}");
                    $skipped++;

                    continue;
                }

                $this->line(($isDryRun ? '[dry-run] ' : '') . "MOVE {$dir} -> {$target}");

                if (! $isDryRun) {
                    File::moveDirectory($dir, $target);
                }
                $moved++;
            }

            foreach (File::files($bucketSource) as $file) {
                $name = $file->getFilename();
                $target = $targetRoot . '/' . $bucket . '/' . $name;

                if (File::exists($target)) {
                    $this->warn("SKIP exists: {$target}");
                    $skipped++;

                    continue;
                }

                $this->line(($isDryRun ? '[dry-run] ' : '') . "MOVE {$file->getPathname()} -> {$target}");

                if (! $isDryRun) {
                    File::move($file->getPathname(), $target);
                }
                $moved++;
            }
        }

        $this->info("Done. Moved: {$moved}, Skipped: {$skipped}" . ($isDryRun ? ' (dry-run)' : ''));

        return self::SUCCESS;
    }
}
