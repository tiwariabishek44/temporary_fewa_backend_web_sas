<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * P3 Hybrid content-storage — CMS singleton VARIANT: `home_pages` (Batch D).
 *
 * Converts the 22 translatable `_en`/`_ne` suffix bases of `home_pages` into the
 * hybrid JSON model in ONE migration:
 *
 *   - each `{base}` becomes a canonical JSON column (single source of truth);
 *   - `{base}_en` / `{base}_ne` become STORED generated columns derived from the
 *     JSON via the LOCKED null-safe expression (§2.4 of the recipe);
 *   - `{base}_ko` is added as the third generated slot.
 *
 * Detected schema (fewaoms_test_*_tenant): all bases collation utf8mb4_unicode_ci.
 * Only `who_title_en` is NOT NULL — every other suffix column is nullable. No
 * translatable suffix column carries an index (only created_by/updated_by FK
 * indexes exist), so there is nothing to drop/re-add in steps 2.3/2.5.
 *
 * Idempotent / resumable (FIX 6): every ADD/DROP/backfill is guarded by an
 * existence check; backfills use `WHERE {base} IS NULL` so re-runs never clobber.
 * Fully reversible (down): restore plain suffix columns, backfill null-safe from
 * JSON, restore who_title_en NOT NULL, drop the JSON columns.
 */
return new class extends Migration
{
    private string $collation = 'utf8mb4_unicode_ci';

    private string $table = 'home_pages';

    /**
     * The one base whose required-locale (`_en`) column is NOT NULL.
     */
    private string $notNullBase = 'who_title';

    /**
     * base => SQL column type for the generated suffix columns. Matches the
     * original per-column DATA_TYPE / length detected from information_schema.
     *
     * @var array<string, string>
     */
    private array $bases = [
        'banner_image_alt' => 'VARCHAR(255)',
        'who_title' => 'VARCHAR(255)',
        'who_subtitle' => 'VARCHAR(255)',
        'who_description' => 'TEXT',
        'who_image_alt' => 'VARCHAR(255)',
        'vision' => 'TEXT',
        'mission' => 'TEXT',
        'objectives' => 'TEXT',
        'president_title' => 'VARCHAR(255)',
        'president_subtitle' => 'VARCHAR(255)',
        'president_body' => 'TEXT',
        'president_name' => 'VARCHAR(255)',
        'president_position' => 'VARCHAR(255)',
        'associates_title' => 'VARCHAR(255)',
        'associates_subtitle' => 'VARCHAR(255)',
        'latest_news_title' => 'VARCHAR(255)',
        'latest_news_cta' => 'VARCHAR(255)',
        'mobile_app_title' => 'VARCHAR(160)',
        'mobile_app_body' => 'TEXT',
        'mobile_app_cta_label' => 'VARCHAR(80)',
        'mobile_app_image_alt' => 'VARCHAR(160)',
        // Added on origin/main (feat: 6 download-app variants) as plain
        // `_en`/`_ne` suffix columns by 2026_07_07_120000_add_mobile_app_extra_
        // fields_to_home_pages_table (which runs BEFORE this conversion). Folded
        // into the hybrid-JSON model here so the new translatable alt-text pair
        // is never left as an unconverted suffix column.
        'mobile_app_image_2_alt' => 'VARCHAR(160)',
    ];

    public function up(): void
    {
        if (! Schema::hasTable($this->table)) {
            return;
        }

        // 1. Add the canonical JSON columns (idempotent per base).
        foreach (array_keys($this->bases) as $base) {
            if (! Schema::hasColumn($this->table, $base)) {
                DB::statement("ALTER TABLE `{$this->table}` ADD COLUMN `{$base}` JSON NULL");
            }
        }

        // 2. For each base whose suffix columns are still PLAIN, backfill the JSON
        //    (strip-null JSON_MERGE_PATCH so a NULL `_ne` becomes an ABSENT key,
        //    not a present-null one) then drop the plain columns.
        foreach (array_keys($this->bases) as $base) {
            // Only the suffix columns that STILL EXIST may be named in the
            // backfill below. MySQL has no DDL transactions, so a crash
            // between the two DROP COLUMN statements leaves one suffix gone
            // and the other present; naming both would make every retry die
            // on the dropped column and strand the tenant mid-migration.
            $plain = array_filter(
                ['en' => "{$base}_en", 'ne' => "{$base}_ne"],
                fn (string $col): bool => $this->plainColumnExists($col)
            );

            if ($plain !== []) {
                $pairs = implode(', ', array_map(
                    static fn (string $loc, string $col): string => "'{$loc}', `{$col}`",
                    array_keys($plain),
                    $plain
                ));

                DB::statement("UPDATE `{$this->table}`
                    SET `{$base}` = JSON_MERGE_PATCH(JSON_OBJECT(), JSON_OBJECT({$pairs}))
                    WHERE `{$base}` IS NULL");

                foreach (["{$base}_en", "{$base}_ne"] as $col) {
                    if ($this->plainColumnExists($col)) {
                        DB::statement("ALTER TABLE `{$this->table}` DROP COLUMN `{$col}`");
                    }
                }
            }
        }

        // 3. Add the generated STORED columns (idempotent per column). Only
        //    who_title_en keeps the original NOT NULL contract.
        foreach ($this->bases as $base => $type) {
            $col = "{$type} COLLATE {$this->collation}";

            foreach (['en', 'ne', 'ko'] as $locale) {
                $column = "{$base}_{$locale}";

                if (Schema::hasColumn($this->table, $column)) {
                    continue;
                }

                $nullability = ($base === $this->notNullBase && $locale === 'en') ? 'NOT NULL' : 'NULL';

                DB::statement("ALTER TABLE `{$this->table}`
                    ADD COLUMN `{$column}` {$col}
                        GENERATED ALWAYS AS (JSON_UNQUOTE(NULLIF(JSON_EXTRACT(`{$base}`, '$.{$locale}'), CAST('null' AS JSON)))) STORED {$nullability}");
            }
        }

        // 4. No translatable suffix column carried an index — nothing to re-add.
    }

    public function down(): void
    {
        if (! Schema::hasTable($this->table) || ! Schema::hasColumn($this->table, $this->notNullBase)) {
            return;
        }

        // Reverse step 3: drop the generated columns (incl. the _ko slot).
        foreach (array_keys($this->bases) as $base) {
            foreach (['en', 'ne', 'ko'] as $locale) {
                $column = "{$base}_{$locale}";
                if (Schema::hasColumn($this->table, $column)) {
                    DB::statement("ALTER TABLE `{$this->table}` DROP COLUMN `{$column}`");
                }
            }
        }

        // Restore the plain suffix columns as NULLABLE first (so ADD COLUMN
        // succeeds on a populated table), then backfill null-safe from the JSON.
        foreach ($this->bases as $base => $type) {
            $col = "{$type} COLLATE {$this->collation}";

            foreach (['en', 'ne'] as $locale) {
                $column = "{$base}_{$locale}";
                if (! Schema::hasColumn($this->table, $column)) {
                    DB::statement("ALTER TABLE `{$this->table}` ADD COLUMN `{$column}` {$col} NULL");
                }
            }

            DB::statement("UPDATE `{$this->table}` SET
                `{$base}_en` = JSON_UNQUOTE(NULLIF(JSON_EXTRACT(`{$base}`, '$.en'), CAST('null' AS JSON))),
                `{$base}_ne` = JSON_UNQUOTE(NULLIF(JSON_EXTRACT(`{$base}`, '$.ne'), CAST('null' AS JSON)))");
        }

        // Restore the original NOT NULL contract on who_title_en.
        DB::statement("ALTER TABLE `{$this->table}`
            MODIFY COLUMN `{$this->notNullBase}_en` VARCHAR(255) COLLATE {$this->collation} NOT NULL");

        // Reverse step 1: drop the JSON columns.
        foreach (array_keys($this->bases) as $base) {
            if (Schema::hasColumn($this->table, $base)) {
                DB::statement("ALTER TABLE `{$this->table}` DROP COLUMN `{$base}`");
            }
        }
    }

    /**
     * True when the column exists AND is a plain (non-generated) column.
     */
    private function plainColumnExists(string $column): bool
    {
        $row = DB::selectOne(
            'SELECT EXTRA FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?',
            [$this->table, $column]
        );

        return $row !== null && ! str_contains(strtoupper((string) $row->EXTRA), 'GENERATED');
    }
};
