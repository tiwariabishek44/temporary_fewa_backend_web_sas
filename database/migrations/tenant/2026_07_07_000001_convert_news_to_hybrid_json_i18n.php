<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * P3 Hybrid content-storage — canonical column-swap recipe (PILOT: `news`).
 *
 * This migration IS the reference the fan-out copies across ~89 tenant tables.
 * It converts the `_en` / `_ne` suffix columns of `news` (bases: title, summary,
 * body) into the hybrid model:
 *
 *   - `{base}` JSON column becomes the single source of truth;
 *   - `{base}_en` / `{base}_ne` become STORED generated columns derived from the
 *     JSON (so every existing read / API key / index / test keeps working);
 *   - `{base}_ko` is added as the third (reserved-but-active) generated slot.
 *
 * ## Idempotent / resumable (FIX 6)
 * Every step below is individually guarded by column/index existence checks, so
 * an interrupted run (e.g. crash between "drop plain columns" and "add generated
 * columns") is safe to re-run — the re-run COMPLETES the migration rather than
 * early-returning. State is detected per column from information_schema.
 *
 * ## Collation (FIX 4)
 * `news` is entirely `utf8mb4_unicode_ci`, hardcoded below. THIS VALUE IS
 * TABLE-SPECIFIC. A fan-out agent MUST read each column's real collation from
 * information_schema and apply that (see docs/plan/p3-hybrid-migration-recipe.md
 * §2.4) — re-collating silently changes ORDER BY / LIKE / index semantics.
 *
 * down() fully reverses this: restore plain suffix columns, backfill them from
 * the JSON, restore the original NOT NULL on title_en, drop the JSON columns.
 */
return new class extends Migration
{
    private string $collation = 'utf8mb4_unicode_ci';

    /**
     * base => [SQL column type for the generated suffix columns, indexed?].
     *
     * `title` matches the original varchar(200); summary/body match text/longtext.
     * Only `title` is indexed (short, sortable/searchable); text/longtext columns
     * cannot be indexed without a prefix length and `news` never sorted on them.
     */
    private array $bases = [
        'title' => ['type' => 'VARCHAR(200)', 'indexed' => true],
        'summary' => ['type' => 'TEXT', 'indexed' => false],
        'body' => ['type' => 'LONGTEXT', 'indexed' => false],
    ];

    public function up(): void
    {
        if (! Schema::hasTable('news')) {
            return;
        }

        // 1. Add the canonical JSON columns (idempotent per base).
        foreach (array_keys($this->bases) as $base) {
            if (! Schema::hasColumn('news', $base)) {
                DB::statement("ALTER TABLE `news` ADD COLUMN `{$base}` JSON NULL");
            }
        }

        // 2. For each base whose suffix columns are still PLAIN (not yet
        //    generated), backfill the JSON then drop the plain columns. Skipped
        //    on a re-run where the columns are already generated.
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

                // Backfill only rows not yet migrated (NULL-safe, re-runnable).
                DB::statement("UPDATE `news`
                    SET `{$base}` = JSON_MERGE_PATCH(JSON_OBJECT(), JSON_OBJECT({$pairs}))
                    WHERE `{$base}` IS NULL");

                // Drop any index that references the plain suffix columns first
                // (news carries none; the fan-out drops its real ones here).
                foreach (["news_{$base}_en_idx", "news_{$base}_ne_idx"] as $idx) {
                    $this->dropIndexIfExists($idx);
                }

                foreach (["{$base}_en", "{$base}_ne"] as $col) {
                    if ($this->plainColumnExists($col)) {
                        DB::statement("ALTER TABLE `news` DROP COLUMN `{$col}`");
                    }
                }
            }
        }

        // 3. Add the generated STORED columns (idempotent per column). title_en
        //    keeps the original NOT NULL contract (title.en is required).
        foreach ($this->bases as $base => $meta) {
            $col = "{$meta['type']} COLLATE {$this->collation}";

            foreach (['en', 'ne', 'ko'] as $locale) {
                $column = "{$base}_{$locale}";

                if (Schema::hasColumn('news', $column)) {
                    continue;
                }

                $nullability = ($base === 'title' && $locale === 'en') ? 'NOT NULL' : 'NULL';

                DB::statement("ALTER TABLE `news`
                    ADD COLUMN `{$column}` {$col}
                        GENERATED ALWAYS AS (JSON_UNQUOTE(NULLIF(JSON_EXTRACT(`{$base}`, '$.{$locale}'), CAST('null' AS JSON)))) STORED {$nullability}");
            }
        }

        // 4. Re-add indexes (idempotent). `news` had none on the suffix columns;
        //    the pilot adds title_en + title_ko to prove indexed generated
        //    columns are used by the planner (the fast-API evidence). The fan-out
        //    re-adds each table's original suffix indexes here.
        foreach ($this->bases as $base => $meta) {
            if (! $meta['indexed']) {
                continue;
            }

            foreach (['en', 'ko'] as $locale) {
                $this->addIndexIfMissing("news_{$base}_{$locale}_idx", "{$base}_{$locale}");
            }
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('news') || ! Schema::hasColumn('news', 'title')) {
            return;
        }

        // Reverse step 4: drop the pilot indexes (conditionally — fan-out tables
        // may not have added _ko / _en indexes).
        foreach (array_keys($this->bases) as $base) {
            foreach (['en', 'ko', 'ne'] as $locale) {
                $this->dropIndexIfExists("news_{$base}_{$locale}_idx");
            }
        }

        // Reverse step 3: drop the generated columns (incl. the _ko slot).
        foreach (array_keys($this->bases) as $base) {
            foreach (['en', 'ne', 'ko'] as $locale) {
                $column = "{$base}_{$locale}";
                if (Schema::hasColumn('news', $column)) {
                    DB::statement("ALTER TABLE `news` DROP COLUMN `{$column}`");
                }
            }
        }

        // Restore the plain suffix columns as NULLABLE first (so ADD COLUMN
        // succeeds on a populated table), then backfill and restore NOT NULL.
        foreach ($this->bases as $base => $meta) {
            $col = "{$meta['type']} COLLATE {$this->collation}";

            foreach (['en', 'ne'] as $locale) {
                $column = "{$base}_{$locale}";
                if (! Schema::hasColumn('news', $column)) {
                    DB::statement("ALTER TABLE `news` ADD COLUMN `{$column}` {$col} NULL");
                }
            }

            DB::statement("UPDATE `news` SET
                `{$base}_en` = JSON_UNQUOTE(NULLIF(JSON_EXTRACT(`{$base}`, '$.en'), CAST('null' AS JSON))),
                `{$base}_ne` = JSON_UNQUOTE(NULLIF(JSON_EXTRACT(`{$base}`, '$.ne'), CAST('null' AS JSON)))");
        }

        // Restore the original NOT NULL contract on title_en.
        DB::statement("ALTER TABLE `news`
            MODIFY COLUMN `title_en` VARCHAR(200) COLLATE {$this->collation} NOT NULL");

        // Reverse step 1: drop the JSON columns.
        foreach (array_keys($this->bases) as $base) {
            if (Schema::hasColumn('news', $base)) {
                DB::statement("ALTER TABLE `news` DROP COLUMN `{$base}`");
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
            ['news', $column]
        );

        return $row !== null && ! str_contains(strtoupper((string) $row->EXTRA), 'GENERATED');
    }

    private function indexExists(string $name): bool
    {
        $row = DB::selectOne(
            'SELECT 1 AS found FROM information_schema.STATISTICS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND INDEX_NAME = ? LIMIT 1',
            ['news', $name]
        );

        return $row !== null;
    }

    private function dropIndexIfExists(string $name): void
    {
        if ($this->indexExists($name)) {
            DB::statement("ALTER TABLE `news` DROP INDEX `{$name}`");
        }
    }

    private function addIndexIfMissing(string $name, string $column): void
    {
        if (! $this->indexExists($name)) {
            DB::statement("ALTER TABLE `news` ADD INDEX `{$name}` (`{$column}`)");
        }
    }
};
