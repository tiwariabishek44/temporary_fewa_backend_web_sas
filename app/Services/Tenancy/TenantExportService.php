<?php

namespace App\Services\Tenancy;

use App\Models\Tenant;
use App\Models\TenantExport;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Symfony\Component\Process\Process;
use ZipArchive;

class TenantExportService
{
    public const RETENTION_DAYS_ADHOC = 7;

    public const RETENTION_DAYS_ARCHIVE = 730;

    /**
     * Run a previously-queued export to completion. Builds:
     *   <tenant_exports>/<tenant_id>/<export_id>/db.sql
     *   <tenant_exports>/<tenant_id>/<export_id>/files.zip   (if storage exists)
     *   <tenant_exports>/<tenant_id>/<export_id>.zip         (final bundle)
     *
     * Intermediate files are removed after the bundle is sealed.
     */
    public function run(TenantExport $export): TenantExport
    {
        $tenant = Tenant::on('central')->findOrFail($export->tenant_id);

        $export->forceFill([
            'status' => TenantExport::STATUS_RUNNING,
            'started_at' => now(),
        ])->save();

        $disk = Storage::disk($export->storage_disk);
        $workDir = "{$tenant->id}/{$export->id}";
        $finalRelative = "{$tenant->id}/{$export->id}.zip";

        try {
            $disk->makeDirectory($workDir);

            $absoluteWorkDir = $disk->path($workDir);
            $sqlPath = $absoluteWorkDir . '/db.sql';

            $this->dumpDatabase($tenant, $sqlPath);

            $tenantStoragePath = $this->resolveTenantStoragePath($tenant);
            $filesZipPath = $absoluteWorkDir . '/files.zip';
            $hasFiles = $this->zipDirectory($tenantStoragePath, $filesZipPath);

            $manifestPath = $absoluteWorkDir . '/manifest.json';
            file_put_contents($manifestPath, json_encode([
                'tenant_id' => $tenant->id,
                'tenant_name' => $tenant->name,
                'database' => $tenant->database()->getName(),
                'export_id' => $export->id,
                'created_at' => now()->toIso8601String(),
                'has_files' => $hasFiles,
            ], JSON_PRETTY_PRINT));

            $absoluteFinal = $disk->path($finalRelative);
            $this->bundle($absoluteFinal, [
                'db.sql' => $sqlPath,
                'manifest.json' => $manifestPath,
            ] + ($hasFiles ? ['files.zip' => $filesZipPath] : []));

            // Drop intermediate working dir
            $disk->deleteDirectory($workDir);

            $retentionDays = $export->requested_by === null
                ? self::RETENTION_DAYS_ARCHIVE
                : self::RETENTION_DAYS_ADHOC;

            $export->forceFill([
                'status' => TenantExport::STATUS_COMPLETED,
                'storage_path' => $finalRelative,
                'size_bytes' => $disk->size($finalRelative),
                'expires_at' => now()->addDays($retentionDays),
                'completed_at' => now(),
            ])->save();

            return $export;
        } catch (\Throwable $e) {
            $export->forceFill([
                'status' => TenantExport::STATUS_FAILED,
                'error_message' => substr($e->getMessage(), 0, 5000),
                'completed_at' => now(),
            ])->save();

            // Clean partial work
            $disk->deleteDirectory($workDir);
            if ($disk->exists($finalRelative)) {
                $disk->delete($finalRelative);
            }

            throw $e;
        }
    }

    private function dumpDatabase(Tenant $tenant, string $outputPath): void
    {
        $database = $tenant->database()->getName();
        if ($database === null || $database === '') {
            throw new RuntimeException("Tenant {$tenant->id} has no database to dump.");
        }

        $central = config('database.connections.central');

        $process = new Process([
            'mysqldump',
            '--host=' . ($central['host'] ?? '127.0.0.1'),
            '--port=' . ($central['port'] ?? '3306'),
            '--user=' . ($central['username'] ?? 'root'),
            '--password=' . ($central['password'] ?? ''),
            '--single-transaction',
            '--quick',
            '--lock-tables=false',
            '--default-character-set=' . ($central['charset'] ?? 'utf8mb4'),
            $database,
        ]);

        // mysqldump output can be large; stream to file.
        $fh = fopen($outputPath, 'wb');
        if ($fh === false) {
            throw new RuntimeException("Could not open dump output file: {$outputPath}");
        }

        $process->setTimeout(1800); // 30 minutes
        $process->run(function ($type, $buffer) use ($fh) {
            if ($type === Process::OUT) {
                fwrite($fh, $buffer);
            }
        });

        fclose($fh);

        if (! $process->isSuccessful()) {
            $err = trim($process->getErrorOutput());
            throw new RuntimeException("mysqldump failed for {$database}: {$err}");
        }
    }

    private function resolveTenantStoragePath(Tenant $tenant): string
    {
        // Phase 3 prefixes per-tenant storage as `storage/tenant{id}/`.
        $base = base_path('storage/' . config('tenancy.filesystem.suffix_base', 'tenant') . $tenant->id);
        return is_dir($base) ? $base : '';
    }

    private function zipDirectory(string $sourceDir, string $zipPath): bool
    {
        if ($sourceDir === '' || ! is_dir($sourceDir)) {
            return false;
        }

        $zip = new ZipArchive();
        $opened = $zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        if ($opened !== true) {
            throw new RuntimeException("Could not create files zip: {$zipPath} (code {$opened})");
        }

        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($sourceDir, \RecursiveDirectoryIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::LEAVES_ONLY,
        );

        $sourceLen = strlen($sourceDir) + 1;
        $added = 0;
        foreach ($iterator as $file) {
            /** @var \SplFileInfo $file */
            if ($file->isDir()) {
                continue;
            }
            $local = substr($file->getPathname(), $sourceLen);
            $zip->addFile($file->getPathname(), $local);
            $added++;
        }

        $zip->close();

        if ($added === 0) {
            @unlink($zipPath);
            return false;
        }

        return true;
    }

    private function bundle(string $outputZip, array $entries): void
    {
        $zip = new ZipArchive();
        $opened = $zip->open($outputZip, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        if ($opened !== true) {
            throw new RuntimeException("Could not create export bundle: {$outputZip} (code {$opened})");
        }

        foreach ($entries as $local => $absolute) {
            if (! is_file($absolute)) {
                continue;
            }
            $zip->addFile($absolute, $local);
        }

        $zip->close();
    }
}
