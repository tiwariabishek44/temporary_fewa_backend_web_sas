<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * P3 Hybrid content-storage — canonical column-swap for `recall_notices`.
 *
 * Follows the proven `news` pilot recipe (see the pilot migration + the fan-out
 * recipe doc). Converts the `_en`/`_ne` suffix columns of `recall_notices`
 * (bases: title, description, reason) into the hybrid model:
 *
 *   - `{base}` JSON column becomes the single source of truth;
 *   - `{base}_en` / `{base}_ne` become STORED generated columns derived from the
 *     JSON (so every existing read / API key / index / test keeps working);
 *   - `{base}_ko` is added as the third generated slot.
 *
 * Idempotent / resumable (per-column existence guards) and fully reversible.
 *
 * ## Collation (FIX 4) — DETECTED from information_schema, not assumed.
 * Every suffix column on `recall_notices` is `utf8mb4_unicode_ci` (verified on a
 * migrated tenant DB), so that value is used verbatim below.
 *
 * ## Nullability variant
 * `recall_notices.title_ne` was NOT NULL in the original schema (unlike the news
 * pilot, whose `_ne` was nullable). This migration preserves that exactly: the
 * generated `title_ne` stays NOT NULL. The trait's save-time guard only enforces
 * the required `en` locale; the admin form + factory always supply `ne`, so the
 * NOT NULL `title_ne` contract is behaviour-preserving.
 */
return new class extends Migration
{
    private string $table = 'recall_notices';

    private string $collation = 'utf8mb4_unicode_ci';

    /**
     * base => [SQL type, en NULLABLE?, ne NULLABLE?, indexed?].
     * `recall_notices` carried no index on any suffix column.
     */
    private array $bases = [
        'title' => ['type' => 'VARCHAR(255)', 'en_null' => false, 'ne_null' => false, 'indexed' => false],
        'description' => ['type' => 'TEXT', 'en_null' => true, 'ne_null' => true, 'indexed' => false],
        'reason' => ['type' => 'VARCHAR(500)', 'en_null' => true, 'ne_null' => true, 'indexed' => false],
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

        // 2. Backfill JSON from the plain suffix columns, then drop them (and any
        //    index that referenced them) — only while they are still PLAIN.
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

        // 3. Add the STORED generated columns (idempotent), preserving the
        //    original per-locale NOT NULL contract; _ko is always nullable.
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

        // 4. Re-add the original suffix indexes (none for this table).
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
        if (! Schema::hasTable($this->table) || ! Schema::hasColumn($this->table, 'title')) {
            return;
        }

        // Reverse step 4: drop suffix indexes (conditionally).
        foreach (array_keys($this->bases) as $base) {
            foreach (['en', 'ko', 'ne'] as $locale) {
                $this->dropIndexIfExists("{$this->table}_{$base}_{$locale}_idx");
            }
        }

        // Reverse step 3: drop generated columns (incl. the _ko slot).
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
                if (! $meta["{$locale}_null"]) {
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
