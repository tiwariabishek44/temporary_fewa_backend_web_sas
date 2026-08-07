<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * P3 Hybrid content-storage — `seo_meta` (fan-out, Batch D — CMS singletons).
 * Follows the pilot `2026_07_07_000001_convert_news_to_hybrid_json_i18n.php`.
 *
 * PROSE FIELDS ONLY (verified against 2025_10_14_184752_create_seo_meta_table.php):
 *   - meta_title            VARCHAR(255)  (nullable)
 *   - meta_description      TEXT          (nullable)
 *   - meta_keywords         TEXT          (nullable)
 *   - og_title              VARCHAR(255)  (nullable)
 *   - og_description        TEXT          (nullable)
 *   - twitter_title         VARCHAR(255)  (nullable)
 *   - twitter_description   TEXT          (nullable)
 *
 * DELIBERATELY LEFT PLAIN (structural / non-prose):
 *   - og_locale_en / og_locale_ne — structural constants ('en_US' / 'ne_NP'),
 *     NOT translatable prose. Kept as ordinary columns.
 *   - og_image, og_type, twitter_card/site/creator/image, canonical_url,
 *     no_index, no_follow, metable_type, metable_id, route_name — structural.
 *
 * All prose columns are utf8mb4_unicode_ci (detected per-column at runtime). No
 * translatable suffix column carries an index (route_name unique + the
 * metable_type/metable_id composite index are untouched). None of the prose
 * `_en` columns were NOT NULL.
 *
 * Every step is idempotent/resumable and fully reversed by down().
 */
return new class extends Migration
{
    private string $table = 'seo_meta';

    /** base => [SQL type for the generated suffix columns, indexed?]. */
    private array $bases = [
        'meta_title' => ['type' => 'VARCHAR(255)', 'indexed' => false],
        'meta_description' => ['type' => 'TEXT', 'indexed' => false],
        'meta_keywords' => ['type' => 'TEXT', 'indexed' => false],
        'og_title' => ['type' => 'VARCHAR(255)', 'indexed' => false],
        'og_description' => ['type' => 'TEXT', 'indexed' => false],
        'twitter_title' => ['type' => 'VARCHAR(255)', 'indexed' => false],
        'twitter_description' => ['type' => 'TEXT', 'indexed' => false],
    ];

    /** No prose `_en` column was NOT NULL — all seo_meta prose is nullable. */
    private array $notNull = [];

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

        // 2. Backfill JSON from the plain suffix columns (null-safe, re-runnable),
        //    then drop the plain columns.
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

                foreach (["{$this->table}_{$base}_en_idx", "{$this->table}_{$base}_ne_idx"] as $idx) {
                    $this->dropIndexIfExists($idx);
                }

                foreach (["{$base}_en", "{$base}_ne"] as $col) {
                    if ($this->plainColumnExists($col)) {
                        DB::statement("ALTER TABLE `{$this->table}` DROP COLUMN `{$col}`");
                    }
                }
            }
        }

        // 3. Add the STORED generated columns (idempotent per column). None of the
        //    prose bases were NOT NULL, so every generated slot is NULLABLE.
        foreach ($this->bases as $base => $meta) {
            $col = "{$meta['type']} COLLATE {$this->collationFor($base)}";

            foreach (['en', 'ne', 'ko'] as $locale) {
                $column = "{$base}_{$locale}";

                if (Schema::hasColumn($this->table, $column)) {
                    continue;
                }

                $nullability = ($locale === 'en' && in_array($base, $this->notNull, true)) ? 'NOT NULL' : 'NULL';

                DB::statement("ALTER TABLE `{$this->table}`
                    ADD COLUMN `{$column}` {$col}
                        GENERATED ALWAYS AS (JSON_UNQUOTE(NULLIF(JSON_EXTRACT(`{$base}`, '$.{$locale}'), CAST('null' AS JSON)))) STORED {$nullability}");
            }
        }

        // 4. Re-add indexes (none existed on the translatable suffix columns).
        foreach ($this->bases as $base => $meta) {
            if (! $meta['indexed']) {
                continue;
            }

            foreach (['en', 'ko'] as $locale) {
                $this->addIndexIfMissing("{$this->table}_{$base}_{$locale}_idx", "{$base}_{$locale}");
            }
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable($this->table) || ! Schema::hasColumn($this->table, array_key_first($this->bases))) {
            return;
        }

        // Reverse step 4: drop any suffix indexes (conditionally).
        foreach (array_keys($this->bases) as $base) {
            foreach (['en', 'ko', 'ne'] as $locale) {
                $this->dropIndexIfExists("{$this->table}_{$base}_{$locale}_idx");
            }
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

        // Restore the plain suffix columns as NULLABLE, then backfill with the
        // SAME null-safe extract. (No NOT NULL to restore for this table.)
        foreach ($this->bases as $base => $meta) {
            $col = "{$meta['type']} COLLATE {$this->collationFor($base)}";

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

        foreach ($this->notNull as $base) {
            $type = $this->bases[$base]['type'];
            DB::statement("ALTER TABLE `{$this->table}`
                MODIFY COLUMN `{$base}_en` {$type} COLLATE {$this->collationFor($base)} NOT NULL");
        }

        // Reverse step 1: drop the JSON columns.
        foreach (array_keys($this->bases) as $base) {
            if (Schema::hasColumn($this->table, $base)) {
                DB::statement("ALTER TABLE `{$this->table}` DROP COLUMN `{$base}`");
            }
        }
    }

    /**
     * Per-column collation of the `{base}_en` suffix column (plain or generated),
     * defaulting to the connection collation (utf8mb4_unicode_ci).
     */
    private function collationFor(string $base): string
    {
        $row = DB::selectOne(
            'SELECT COLLATION_NAME FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?',
            [$this->table, "{$base}_en"]
        );

        return $row?->COLLATION_NAME ?: 'utf8mb4_unicode_ci';
    }

    private function plainColumnExists(string $column): bool
    {
        $row = DB::selectOne(
            'SELECT EXTRA FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?',
            [$this->table, $column]
        );

        return $row !== null && ! str_contains(strtoupper((string) $row->EXTRA), 'GENERATED');
    }

    private function indexExists(string $name): bool
    {
        $row = DB::selectOne(
            'SELECT 1 AS found FROM information_schema.STATISTICS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND INDEX_NAME = ? LIMIT 1',
            [$this->table, $name]
        );

        return $row !== null;
    }

    private function dropIndexIfExists(string $name): void
    {
        if ($this->indexExists($name)) {
            DB::statement("ALTER TABLE `{$this->table}` DROP INDEX `{$name}`");
        }
    }

    private function addIndexIfMissing(string $name, string $column): void
    {
        if (! $this->indexExists($name)) {
            DB::statement("ALTER TABLE `{$this->table}` ADD INDEX `{$name}` (`{$column}`)");
        }
    }
};
