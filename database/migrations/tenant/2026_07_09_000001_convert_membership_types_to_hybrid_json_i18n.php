<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * P3 Hybrid content-storage — canonical column-swap for `membership_types`.
 *
 * Follows the proven `news`/`board_members` recipe. Bases: name, description.
 * Each `{base}_en`/`{base}_ne` suffix column becomes a STORED generated column
 * derived from a canonical `{base}` JSON column; `{base}_ko` is added.
 *
 * Idempotent / resumable and fully reversible.
 *
 * ## Collation (FIX 4) — DETECTED: every suffix column is `utf8mb4_unicode_ci`.
 *
 * ## Index
 * `membership_types` is ordered by `name_en` in many read paths
 * (`MembershipType::scopeOrdered`, `TypeTable`, `LocationAnalytics`,
 * `RequestTable`). The original schema carried NO btree index on `name_en`
 * (only `code` unique + `is_lifetime`), so — mirroring the `news`/`board_members`
 * pilots which add an index to make the sortable generated column real — this
 * migration ADDS `name_en` + `name_ko` indexes. Additive and reversible.
 *
 * ## NOT NULL
 * `name_en` was NOT NULL; preserved on the generated `_en` column. All other
 * `_en`/`_ne`/`_ko` are nullable.
 */
return new class extends Migration
{
    private string $table = 'membership_types';

    private string $collation = 'utf8mb4_unicode_ci';

    /**
     * base => ['locales' => [locale => ['type' => SQL, 'null' => bool]], 'indexed' => bool].
     */
    private array $bases = [
        'name' => [
            'locales' => [
                'en' => ['type' => 'VARCHAR(255)', 'null' => false],
                'ne' => ['type' => 'VARCHAR(255)', 'null' => true],
                'ko' => ['type' => 'VARCHAR(255)', 'null' => true],
            ],
            'indexed' => true,
        ],
        'description' => [
            'locales' => [
                'en' => ['type' => 'TEXT', 'null' => true],
                'ne' => ['type' => 'TEXT', 'null' => true],
                'ko' => ['type' => 'TEXT', 'null' => true],
            ],
            'indexed' => false,
        ],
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
            foreach ($meta['locales'] as $locale => $spec) {
                $column = "{$base}_{$locale}";

                if (Schema::hasColumn($this->table, $column)) {
                    continue;
                }

                // NULLIF(..., CAST('null' AS JSON)) maps a present-but-JSON-null value
                // ({"en":null}, as an optional blank field writes) to SQL NULL — a bare
                // JSON_UNQUOTE(JSON_EXTRACT(...)) would yield the literal string 'null'.
                $nullability = ($spec['null'] ?? true) ? 'NULL' : 'NOT NULL';
                $col = "{$spec['type']} COLLATE {$this->collation}";

                DB::statement("ALTER TABLE `{$this->table}`
                    ADD COLUMN `{$column}` {$col}
                        GENERATED ALWAYS AS (JSON_UNQUOTE(NULLIF(JSON_EXTRACT(`{$base}`, '$.{$locale}'), CAST('null' AS JSON)))) STORED {$nullability}");
            }
        }

        foreach ($this->bases as $base => $meta) {
            if (! ($meta['indexed'] ?? false)) {
                continue;
            }

            foreach (['en', 'ko'] as $locale) {
                $this->addIndexIfMissing("{$this->table}_{$base}_{$locale}_idx", "{$base}_{$locale}");
            }
        }
    }

    public function down(): void
    {
        $firstBase = array_key_first($this->bases);

        if (! Schema::hasTable($this->table) || ! Schema::hasColumn($this->table, $firstBase)) {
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
            foreach (['en', 'ne'] as $locale) {
                $spec = $meta['locales'][$locale];
                $column = "{$base}_{$locale}";
                if (! Schema::hasColumn($this->table, $column)) {
                    $col = "{$spec['type']} COLLATE {$this->collation}";
                    DB::statement("ALTER TABLE `{$this->table}` ADD COLUMN `{$column}` {$col} NULL");
                }
            }

            DB::statement("UPDATE `{$this->table}` SET
                `{$base}_en` = JSON_UNQUOTE(NULLIF(JSON_EXTRACT(`{$base}`, '$.en'), CAST('null' AS JSON))),
                `{$base}_ne` = JSON_UNQUOTE(NULLIF(JSON_EXTRACT(`{$base}`, '$.ne'), CAST('null' AS JSON)))");

            foreach (['en', 'ne'] as $locale) {
                $spec = $meta['locales'][$locale];
                if (! ($spec['null'] ?? true)) {
                    $col = "{$spec['type']} COLLATE {$this->collation}";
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
