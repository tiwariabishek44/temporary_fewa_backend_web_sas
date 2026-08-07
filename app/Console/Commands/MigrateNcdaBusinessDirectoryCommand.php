<?php

namespace App\Console\Commands;

use App\Models\Tenant;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class MigrateNcdaBusinessDirectoryCommand extends Command
{
    protected $signature = 'ncda:business-directory:migrate {--tenant=ncda : Tenant slug} {--dry-run : Count only, write nothing}';

    protected $description = 'One-time idempotent copy of NCDA business_* rows into ncda_business_* tables.';

    /** Source → fork table map, in FK-safe insertion order. */
    private const TABLES = [
        'business_categories' => 'ncda_business_categories',
        'business_listing_field_definitions' => 'ncda_business_listing_field_definitions',
        'business_listings' => 'ncda_business_listings',
        'business_listing_field_values' => 'ncda_business_listing_field_values',
        'business_directory_audit_logs' => 'ncda_business_directory_audit_logs',
    ];

    private const DISK = 'public';

    /** Storage subpath prefixes: original module's, and the fork's own (App\Services\NcdaBusinessDirectory\ListingImageStore). */
    private const IMAGE_OLD_PREFIX = 'business-directory/';

    private const IMAGE_NEW_PREFIX = 'ncda-business-directory/';

    public function handle(): int
    {
        $slug = (string) $this->option('tenant');
        if ($slug !== 'ncda') {
            $this->error("Refusing to run for tenant '{$slug}': this fork is NCDA-only.");

            return self::FAILURE;
        }

        $tenant = Tenant::where('slug', $slug)->first();
        if ($tenant === null) {
            $this->error("Tenant '{$slug}' not found.");

            return self::FAILURE;
        }

        $dryRun = (bool) $this->option('dry-run');

        $tenant->run(function () use ($dryRun): void {
            foreach (self::TABLES as $src => $dest) {
                $rows = DB::table($src)->get();
                $this->line(($dryRun ? '[dry-run] ' : '')."{$src} → {$dest}: {$rows->count()} rows");
                if ($dryRun || $rows->isEmpty()) {
                    continue;
                }

                $records = $rows->map(fn ($r) => (array) $r)->all();

                // The localized columns are hybrid JSON: a writable JSON base column
                // (e.g. `name`, `label`) plus `*_en`/`*_ne`/`*_ko` mirrors declared
                // GENERATED ALWAYS ... STORED. Generated columns are read-only in MySQL,
                // so writing them raises ER_GENERATED_COLUMN_NON_PRIOR (3105). $rows carries
                // them (SELECT * returns them), hence they must be stripped from both the
                // insert payload and the update list — MySQL recomputes them from the base.
                $generated = $this->generatedColumns($dest);
                if ($generated !== []) {
                    $records = array_map(
                        fn (array $record) => array_diff_key($record, array_flip($generated)),
                        $records
                    );
                }

                $columns = array_keys($records[0]);
                $update = array_values(array_diff($columns, ['id']));

                foreach (array_chunk($records, 500) as $chunk) {
                    DB::table($dest)->upsert($chunk, ['id'], $update);
                }
            }

            if (! $dryRun) {
                $this->isolateImageFiles();
            }
        });

        $this->info($dryRun ? 'Dry run complete — no rows written.' : 'NCDA business-directory data copied.');

        return self::SUCCESS;
    }

    /**
     * Returns the names of a table's generated (computed) columns as reported by
     * MySQL, so callers can exclude them from writes. Discovered from
     * information_schema rather than hardcoded so new locale mirrors are handled
     * without touching this command. Empty for tables with no generated columns.
     *
     * @return list<string>
     */
    private function generatedColumns(string $table): array
    {
        $rows = DB::select(
            'SELECT COLUMN_NAME FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND EXTRA LIKE ?',
            [$table, '%GENERATED%']
        );

        return array_map(fn ($row) => $row->COLUMN_NAME, $rows);
    }

    /**
     * Post-copy step: the fork's image storage subpath is isolated from the
     * original module's (ncda-business-directory/<id> vs business-directory/<id>)
     * so that deleting a fork listing's images never touches the original's
     * files (kept as a rollback safety net). Copies (not moves) the underlying
     * files on the public disk for migrated rows and rewrites the fork's path
     * columns to the new prefix. Idempotent: rows already carrying the new
     * prefix are left untouched.
     */
    private function isolateImageFiles(): void
    {
        $listings = DB::table('ncda_business_listings')->select('id', 'banner_path', 'profile_image_path')->get();

        foreach ($listings as $listing) {
            $updates = [];

            foreach (['banner_path', 'profile_image_path'] as $column) {
                $migrated = $this->migrateImageFile($listing->{$column});
                if ($migrated !== null && $migrated !== $listing->{$column}) {
                    $updates[$column] = $migrated;
                }
            }

            if ($updates !== []) {
                DB::table('ncda_business_listings')->where('id', $listing->id)->update($updates);
            }
        }

        $fieldValues = DB::table('ncda_business_listing_field_values')->select('id', 'value_image_path')->get();

        foreach ($fieldValues as $fieldValue) {
            $migrated = $this->migrateImageFile($fieldValue->value_image_path);
            if ($migrated !== null && $migrated !== $fieldValue->value_image_path) {
                DB::table('ncda_business_listing_field_values')->where('id', $fieldValue->id)->update([
                    'value_image_path' => $migrated,
                ]);
            }
        }
    }

    /**
     * Copies a single stored file from the original module's subpath to the
     * fork's own subpath and returns the rewritten path. Returns the input
     * unchanged when it's null or doesn't carry the original prefix (already
     * migrated, or never pointed at the shared storage in the first place).
     */
    private function migrateImageFile(?string $path): ?string
    {
        if ($path === null || ! str_starts_with($path, self::IMAGE_OLD_PREFIX)) {
            return $path;
        }

        $newPath = self::IMAGE_NEW_PREFIX.substr($path, strlen(self::IMAGE_OLD_PREFIX));

        if (Storage::disk(self::DISK)->exists($path) && ! Storage::disk(self::DISK)->exists($newPath)) {
            Storage::disk(self::DISK)->copy($path, $newPath);
        }

        return $newPath;
    }
}
