<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * P3 Hybrid content-storage — canonical column-swap for `availability_network_fields` (availability-map field definitions). Bases:
 * label, placeholder, help.
 *
 * Each `{base}_en`/`{base}_ne` suffix column becomes a STORED generated column
 * derived from a canonical `{base}` JSON column; `{base}_ko` is added. Follows
 * the proven `news`/`board_members` pilot recipe; idempotent/resumable and
 * fully reversible.
 *
 * ## Null-safety (deviation from the pilot's generated-column SQL) — on
 * MySQL 9.6 the recipe's `JSON_UNQUOTE(JSON_EXTRACT(base,'$.x'))` yields the
 * literal string "null" when the JSON key is present with a JSON null value
 * (only an ABSENT key gives SQL NULL). That corrupts nullable-locale reads +
 * fallback. This migration wraps the extract in
 * `IF(JSON_TYPE(...) = 'NULL', NULL, JSON_UNQUOTE(...))` so a JSON null value
 * maps to SQL NULL while a legitimate literal "null" string is preserved —
 * matching the ORIGINAL plain-column NULL semantics exactly.
 *
 * ## Collation (FIX 4) — DETECTED: every suffix column is `utf8mb4_unicode_ci`.
 *
 * ## Index — the original schema carried NO index on any suffix column
 * (`slug` unique + `status` index only), so — per "no speculative indexes on
 * unindexed suffixes" — this migration adds NONE.
 *
 * ## NOT NULL — `label_en` was NOT NULL; preserved on the generated `_en`
 * column. `placeholder` (VARCHAR 160) and `help` (VARCHAR 255) are nullable.
 */
return new class extends Migration
{
    private string $table = 'availability_network_fields';

    private string $collation = 'utf8mb4_unicode_ci';

    /**
     * base => [SQL type, en NULLABLE?, ne NULLABLE?, indexed?].
     */
    private array $bases = [
        'label' => ['type' => 'VARCHAR(160)', 'en_null' => false, 'ne_null' => true, 'indexed' => false],
        'placeholder' => ['type' => 'VARCHAR(160)', 'en_null' => true, 'ne_null' => true, 'indexed' => false],
        'help' => ['type' => 'VARCHAR(255)', 'en_null' => true, 'ne_null' => true, 'indexed' => false],
    ];

    public function up(): void
    {
        if (! Schema::hasTable($this->table)) {
            return;
        }

        foreach (array_keys($this->bases) as $base) {
            if (! Schema::hasColumn($this->table, $base)) {
                DB::statement("ALTER TABLE `{$this->table}` ADD COLUMN `{$base}` JSON NULL");
            }
        }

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

        foreach ($this->bases as $base => $meta) {
            $col = "{$meta['type']} COLLATE {$this->collation}";

            foreach (['en', 'ne', 'ko'] as $locale) {
                $column = "{$base}_{$locale}";

                if (Schema::hasColumn($this->table, $column)) {
                    continue;
                }

                $nullability = $this->nullabilityFor($meta, $locale);

                DB::statement("ALTER TABLE `{$this->table}`
                    ADD COLUMN `{$column}` {$col}
                        GENERATED ALWAYS AS (JSON_UNQUOTE(NULLIF(JSON_EXTRACT(`{$base}`, '$.{$locale}'), CAST('null' AS JSON)))) STORED {$nullability}");
            }
        }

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
        if (! Schema::hasTable($this->table) || ! Schema::hasColumn($this->table, 'label')) {
            return;
        }

        foreach (array_keys($this->bases) as $base) {
            foreach (['en', 'ko', 'ne'] as $locale) {
                $this->dropIndexIfExists("{$this->table}_{$base}_{$locale}_idx");
            }
        }

        foreach (array_keys($this->bases) as $base) {
            foreach (['en', 'ne', 'ko'] as $locale) {
                $column = "{$base}_{$locale}";
                if (Schema::hasColumn($this->table, $column)) {
                    DB::statement("ALTER TABLE `{$this->table}` DROP COLUMN `{$column}`");
                }
            }
        }

        foreach ($this->bases as $base => $meta) {
            $col = "{$meta['type']} COLLATE {$this->collation}";

            foreach (['en', 'ne'] as $locale) {
                $column = "{$base}_{$locale}";
                if (! Schema::hasColumn($this->table, $column)) {
                    DB::statement("ALTER TABLE `{$this->table}` ADD COLUMN `{$column}` {$col} NULL");
                }
            }

            DB::statement("UPDATE `{$this->table}` SET
                `{$base}_en` = JSON_UNQUOTE(NULLIF(JSON_EXTRACT(`{$base}`, '$.en'), CAST('null' AS JSON))),
                `{$base}_ne` = JSON_UNQUOTE(NULLIF(JSON_EXTRACT(`{$base}`, '$.ne'), CAST('null' AS JSON)))");

            foreach (['en', 'ne'] as $locale) {
                if (! $meta["{$locale}_null"]) {
                    DB::statement("ALTER TABLE `{$this->table}`
                        MODIFY COLUMN `{$base}_{$locale}` {$col} NOT NULL");
                }
            }
        }

        foreach (array_keys($this->bases) as $base) {
            if (Schema::hasColumn($this->table, $base)) {
                DB::statement("ALTER TABLE `{$this->table}` DROP COLUMN `{$base}`");
            }
        }
    }

    /**
     * @param  array{en_null: bool, ne_null: bool}  $meta
     */
    private function nullabilityFor(array $meta, string $locale): string
    {
        if ($locale === 'ko') {
            return 'NULL';
        }

        return $meta["{$locale}_null"] ? 'NULL' : 'NOT NULL';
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
