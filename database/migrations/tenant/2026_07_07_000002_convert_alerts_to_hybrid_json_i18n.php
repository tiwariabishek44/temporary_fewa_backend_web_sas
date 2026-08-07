<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * P3 Hybrid content-storage — `alerts` (fan-out of the `news` pilot recipe).
 *
 * Bases: `title` (VARCHAR(200)), `body` (TEXT).
 *
 * VARIANT (flagged): unlike most content tables, `alerts` has BOTH locales
 * NOT NULL on every base — `title_en`, `title_ne`, `body_en`, `body_ne` are all
 * NOT NULL (the admin composer requires en + ne). The generated columns preserve
 * that exactly: `_en` and `_ne` stay NOT NULL, `_ko` is the new nullable slot.
 * `$notNull` below encodes this per (base, locale).
 *
 * Collation: table + every suffix column is utf8mb4_unicode_ci (verified from the
 * live tenant schema; no per-column override). Idempotent / resumable per FIX 6.
 * `alerts` carries NO index on any suffix column, so there is no index to drop or
 * re-add.
 */
return new class extends Migration
{
    private string $table = 'alerts';

    private string $collation = 'utf8mb4_unicode_ci';

    /** base => [SQL type for the generated suffix columns, indexed?]. */
    private array $bases = [
        'title' => ['type' => 'VARCHAR(200)', 'indexed' => false],
        'body' => ['type' => 'TEXT', 'indexed' => false],
    ];

    /** base => list of locales whose generated suffix column stays NOT NULL. */
    private array $notNull = [
        'title' => ['en', 'ne'],
        'body' => ['en', 'ne'],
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

        // 2. Backfill JSON from the plain suffix columns, then drop the plain
        //    columns (skipped on a re-run where they are already generated).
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

        // 3. Add the STORED generated columns (idempotent per column), preserving
        //    the original NOT NULL contract per (base, locale); `_ko` is new+NULL.
        foreach ($this->bases as $base => $meta) {
            $col = "{$meta['type']} COLLATE {$this->collation}";

            foreach (['en', 'ne', 'ko'] as $locale) {
                $column = "{$base}_{$locale}";

                if (Schema::hasColumn($this->table, $column)) {
                    continue;
                }

                $nullability = in_array($locale, $this->notNull[$base] ?? [], true) ? 'NOT NULL' : 'NULL';

                DB::statement("ALTER TABLE `{$this->table}`
                    ADD COLUMN `{$column}` {$col}
                        GENERATED ALWAYS AS (JSON_UNQUOTE(NULLIF(JSON_EXTRACT(`{$base}`, '$.{$locale}'), CAST('null' AS JSON)))) STORED {$nullability}");
            }
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable($this->table) || ! Schema::hasColumn($this->table, 'title')) {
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

        // Restore plain suffix columns as NULLABLE first (so ADD COLUMN succeeds
        // on a populated table), backfill from JSON, then restore NOT NULL.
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
                if (in_array($locale, $this->notNull[$base] ?? [], true)) {
                    DB::statement("ALTER TABLE `{$this->table}`
                        MODIFY COLUMN `{$base}_{$locale}` {$col} NOT NULL");
                }
            }
        }

        // Reverse step 1: drop the JSON columns.
        foreach (array_keys($this->bases) as $base) {
            if (Schema::hasColumn($this->table, $base)) {
                DB::statement("ALTER TABLE `{$this->table}` DROP COLUMN `{$base}`");
            }
        }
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
};
