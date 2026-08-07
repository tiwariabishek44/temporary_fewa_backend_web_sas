<?php

declare(strict_types=1);

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Symfony\Component\Process\Process;

class DumpTenantSchema extends Command
{
    protected $signature = 'tenants:dump-schema
        {--check : Verify the existing dump is current; exit 1 if stale (CI mode)}
        {--keep-temp : Skip dropping the temp DB after dumping (debug)}';

    protected $description = 'Generate database/schema/tenant-schema.sql so fresh tenants skip 170+ sequential migrations and load the schema in ~2s. The dump is consumed by ProvisionTenantJob::stepMigrate.';

    private const TARGET = 'database/schema/tenant-schema.sql';

    private const HEADER_CUTOFF_MARKER = '-- Cutoff migration:';

    public function handle(): int
    {
        $targetPath = base_path(self::TARGET);
        $latestMigration = $this->latestTenantMigrationName();

        if ($this->option('check')) {
            return $this->runCheck($targetPath, $latestMigration);
        }

        File::ensureDirectoryExists(dirname($targetPath));

        $tempDb = 'fewaoms_tenant_schema_dump_tmp';
        $this->info('Generating tenant schema dump…');
        $this->line("  Source: temp DB '{$tempDb}' (will run all migrations from scratch)");

        $this->createTempDatabase($tempDb);

        try {
            $this->configureTempConnection($tempDb);

            $this->line('  Running migrations…');
            $exitCode = Artisan::call('migrate', [
                '--database' => 'tenant_dump_temp',
                '--path' => 'database/migrations/tenant',
                '--force' => true,
            ]);
            if ($exitCode !== 0) {
                $this->error('migrate failed:');
                $this->line(Artisan::output());

                return self::FAILURE;
            }

            $this->line('  Dumping schema…');
            $sql = $this->mysqldump($tempDb);
            $header = $this->buildHeader($latestMigration);
            File::put($targetPath, $header.$sql);
        } finally {
            if (! $this->option('keep-temp')) {
                $this->dropTempDatabase($tempDb);
            }
        }

        $bytes = filesize($targetPath) ?: 0;
        $this->info("Wrote: {$targetPath} ({$this->humanBytes($bytes)})");
        $this->info("Cutoff: {$latestMigration}");

        return self::SUCCESS;
    }

    private function runCheck(string $targetPath, string $latestMigration): int
    {
        if (! file_exists($targetPath)) {
            $this->error('Schema dump is missing: '.self::TARGET);
            $this->error('Run: php artisan tenants:dump-schema');

            return self::FAILURE;
        }

        $existingCutoff = $this->extractCutoffFromDump($targetPath);
        if ($existingCutoff === null) {
            $this->error('Schema dump has no cutoff header — regenerate it.');
            $this->error('Run: php artisan tenants:dump-schema');

            return self::FAILURE;
        }

        if ($existingCutoff !== $latestMigration) {
            $this->error('Schema dump is stale!');
            $this->error("  Dump cutoff:       {$existingCutoff}");
            $this->error("  Latest migration:  {$latestMigration}");
            $this->error('Run locally:        php artisan tenants:dump-schema');
            $this->error('Then commit:        '.self::TARGET);

            return self::FAILURE;
        }

        $this->info("Schema dump is current (cutoff: {$existingCutoff}).");

        return self::SUCCESS;
    }

    private function latestTenantMigrationName(): string
    {
        $dir = base_path('database/migrations/tenant');
        $files = File::glob($dir.'/*.php') ?: [];
        if ($files === []) {
            throw new \RuntimeException("No tenant migrations found at {$dir}");
        }
        sort($files, SORT_STRING);

        return pathinfo(end($files), PATHINFO_FILENAME);
    }

    private function extractCutoffFromDump(string $path): ?string
    {
        $handle = fopen($path, 'r');
        if ($handle === false) {
            return null;
        }
        try {
            for ($i = 0; $i < 20; $i++) {
                $line = fgets($handle);
                if ($line === false) {
                    return null;
                }
                if (str_starts_with(trim($line), self::HEADER_CUTOFF_MARKER)) {
                    return trim(substr(trim($line), strlen(self::HEADER_CUTOFF_MARKER)));
                }
            }
        } finally {
            fclose($handle);
        }

        return null;
    }

    private function buildHeader(string $cutoff): string
    {
        $generatedAt = now()->toIso8601String();

        return implode("\n", [
            '-- Tenant schema dump (auto-generated). Do not hand-edit.',
            '-- Regenerate with: php artisan tenants:dump-schema',
            self::HEADER_CUTOFF_MARKER.' '.$cutoff,
            "-- Generated at: {$generatedAt}",
            '-- Loaded by: ProvisionTenantJob::stepMigrate (skips 170+ sequential migrations)',
            '',
            'SET FOREIGN_KEY_CHECKS=0;',
            '',
        ])."\n";
    }

    private function createTempDatabase(string $name): void
    {
        DB::connection('mysql')->statement("DROP DATABASE IF EXISTS `{$name}`");
        DB::connection('mysql')->statement(
            "CREATE DATABASE `{$name}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
        );
    }

    private function dropTempDatabase(string $name): void
    {
        DB::connection('mysql')->statement("DROP DATABASE IF EXISTS `{$name}`");
    }

    private function configureTempConnection(string $dbName): void
    {
        $base = Config::get('database.connections.mysql');
        Config::set('database.connections.tenant_dump_temp', array_merge($base, [
            'database' => $dbName,
        ]));
        DB::purge('tenant_dump_temp');
    }

    private function mysqldump(string $database): string
    {
        $mysql = Config::get('database.connections.mysql');
        $args = [
            'mysqldump',
            '--no-tablespaces',
            '--skip-comments',
            '--skip-add-drop-table',
            '--skip-set-charset',
            '--default-character-set=utf8mb4',
            '--single-transaction',
            // Suppress GTID_PURGED / SQL_LOG_BIN preamble. On a GTID-enabled
            // MySQL server mysqldump otherwise emits `SET @@GLOBAL.GTID_PURGED`
            // + `SET @@SESSION.SQL_LOG_BIN=0`, which break the schema-load path
            // (ProvisionTenantJob::stepMigrate runs the file via DB::unprepared
            // and has no SUPER privilege). Keeps the dump environment-agnostic.
            '--set-gtid-purged=OFF',
            '--host='.($mysql['host'] ?? '127.0.0.1'),
            '--port='.($mysql['port'] ?? '3306'),
            '--user='.$mysql['username'],
            '--password='.$mysql['password'],
            $database,
        ];

        $process = new Process($args);
        $process->setTimeout(120);
        $process->run();
        if (! $process->isSuccessful()) {
            throw new \RuntimeException('mysqldump failed: '.$process->getErrorOutput());
        }

        return $process->getOutput();
    }

    private function humanBytes(int $bytes): string
    {
        if ($bytes < 1024) {
            return "{$bytes} B";
        }
        if ($bytes < 1024 * 1024) {
            return number_format($bytes / 1024, 1).' KB';
        }

        return number_format($bytes / 1024 / 1024, 1).' MB';
    }
}
