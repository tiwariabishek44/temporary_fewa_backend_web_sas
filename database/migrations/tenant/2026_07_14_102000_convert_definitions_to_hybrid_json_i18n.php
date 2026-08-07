<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * P3 Hybrid content-storage — column-swap for `definitions`.
 *
 * WHY (scoped requirement change): the catalog is English-only, but the
 * GLOSSARY specifically must read in English AND Nepali — it is the page that
 * teaches a pharmacist what the catalog's words mean, and a Nepali reader
 * cannot learn from English definitions. This exception covers `definitions`
 * ONLY. Generics, brands and companies stay English-only.
 *
 * Bases: name, explanation, example, example_explained.
 * `group`, `level`, `sort_order` are scalars and are NOT touched.
 *
 * ## HOW THIS DIFFERS FROM THE OTHER 85 CONVERSIONS — READ THIS FIRST
 *
 * Every prior conversion (news, legal_documents, …) started from `title_en` +
 * `title_ne` PLAIN columns and added a NEW `title` JSON base. The base name was
 * free. Here it is NOT: this table was built English-only three commits ago, so
 * the plain column is called `name` — which is exactly the name the JSON base
 * must take. `ADD COLUMN name JSON` would collide with the live column.
 *
 * So step 1 RENAMES the English column out of the way:
 *
 *     `name` VARCHAR(160) NOT NULL   ──CHANGE COLUMN──▶   `name_en` VARCHAR(160) NOT NULL
 *
 * `CHANGE COLUMN` is a rename, not a copy — the rows are never re-inserted and
 * cannot be lost. After it, the table is in precisely the shape every other
 * conversion starts from (plain `{base}_en`, no `{base}_ne`, no JSON base), and
 * steps 2-4 below are the proven legal_documents recipe, verbatim.
 *
 * NON-DESTRUCTIVE, and proven so: `DefinitionsHybridJsonMigrationTest` seeds 16
 * real rows, runs down() then up(), and asserts a byte-identical snapshot of all
 * 16 across the round trip.
 *
 * ## NULLABILITY
 * `name`/`explanation` were NOT NULL → their generated `_en` stays NOT NULL (and
 * App\Models\Definition declares them in $translatableNotNull, so the model
 * throws a readable error at save time instead of a MySQL 1048 far from cause).
 * `example`/`example_explained` were nullable → stay nullable.
 * `_ne` and `_ko` are ALWAYS nullable: Nepali starts EMPTY. DIMS ships English
 * only, and pharmacology definitions are not something to machine-translate and
 * present as authoritative — NCDA supplies the Nepali through the admin.
 * The public page falls back to English until they do (Definition::localized()).
 *
 * ## INDEXES
 * The only index is (`group`, `sort_order`) — both scalar, both untouched. No
 * suffix column carried an index, so there is none to drop or re-add.
 *
 * Idempotent / resumable: every step is guarded, so a crash between two of
 * MySQL's non-transactional DDL statements leaves the migration re-runnable.
 */
return new class extends Migration
{
    private string $table = 'definitions';

    private string $collation = 'utf8mb4_unicode_ci';

    /**
     * base => [SQL type of the ORIGINAL English column, was it NULLABLE?].
     */
    private array $bases = [
        'name' => ['type' => 'VARCHAR(160)', 'nullable' => false],
        'explanation' => ['type' => 'TEXT', 'nullable' => false],
        'example' => ['type' => 'TEXT', 'nullable' => true],
        'example_explained' => ['type' => 'TEXT', 'nullable' => true],
    ];

    public function up(): void
    {
        if (! Schema::hasTable($this->table)) {
            return;
        }

        foreach ($this->bases as $base => $meta) {
            // ── 1. Move the English column out of the base's way. ────────────
            // Only when `{base}` is still the ORIGINAL scalar column (not the
            // JSON base a previous, half-finished run already created).
            if ($this->plainColumnExists($base) && ! $this->columnIsJson($base)) {
                if (Schema::hasColumn($this->table, "{$base}_en")) {
                    // A prior run already produced `{base}_en` and then died
                    // before dropping `{base}`. The rename would collide; the
                    // English text is already safe in the suffix column.
                    DB::statement("ALTER TABLE `{$this->table}` DROP COLUMN `{$base}`");
                } else {
                    $null = $meta['nullable'] ? 'NULL' : 'NOT NULL';

                    DB::statement("ALTER TABLE `{$this->table}`
                        CHANGE COLUMN `{$base}` `{$base}_en` {$meta['type']} COLLATE {$this->collation} {$null}");
                }
            }

            // ── 2. The canonical JSON base. ─────────────────────────────────
            if (! Schema::hasColumn($this->table, $base)) {
                DB::statement("ALTER TABLE `{$this->table}` ADD COLUMN `{$base}` JSON NULL");
            }

            // ── 3. Backfill English into it, then drop the plain suffix. ─────
            // Guarded on the column still being PLAIN: once step 4 has run it is
            // a generated column and both naming it here and dropping it would
            // be wrong.
            if ($this->plainColumnExists("{$base}_en")) {
                DB::statement("UPDATE `{$this->table}`
                    SET `{$base}` = JSON_OBJECT('en', `{$base}_en`)
                    WHERE `{$base}` IS NULL");

                DB::statement("ALTER TABLE `{$this->table}` DROP COLUMN `{$base}_en`");
            }

            // ── 4. The generated read surface: _en, _ne, _ko. ────────────────
            // NULLIF(..., CAST('null' AS JSON)) maps a JSON null to SQL NULL —
            // without it a `{"example": null}` row renders the literal string
            // "null" on the page. (MySQL 8 only; MariaDB rejects this cast —
            // see CLAUDE.md "Databases" rule 3.)
            foreach (['en', 'ne', 'ko'] as $locale) {
                $column = "{$base}_{$locale}";

                if (Schema::hasColumn($this->table, $column)) {
                    continue;
                }

                $null = $this->nullabilityFor($meta, $locale);

                DB::statement("ALTER TABLE `{$this->table}`
                    ADD COLUMN `{$column}` {$meta['type']} COLLATE {$this->collation}
                        GENERATED ALWAYS AS (JSON_UNQUOTE(NULLIF(JSON_EXTRACT(`{$base}`, '$.{$locale}'), CAST('null' AS JSON)))) STORED {$null}");
            }
        }
    }

    /**
     * Reverse the swap: JSON base → the original scalar `{base}` column,
     * carrying the English value. Any Nepali/Korean text is DISCARDED — that is
     * inherent to reverting to an English-only schema, and is why the round-trip
     * test asserts on the English snapshot.
     */
    public function down(): void
    {
        if (! Schema::hasTable($this->table)) {
            return;
        }

        foreach ($this->bases as $base => $meta) {
            if (! $this->columnIsJson($base)) {
                continue;
            }

            foreach (['en', 'ne', 'ko'] as $locale) {
                if (Schema::hasColumn($this->table, "{$base}_{$locale}")) {
                    DB::statement("ALTER TABLE `{$this->table}` DROP COLUMN `{$base}_{$locale}`");
                }
            }

            // Park the JSON aside so the scalar column can retake its name.
            DB::statement("ALTER TABLE `{$this->table}` CHANGE COLUMN `{$base}` `{$base}__json` JSON NULL");

            DB::statement("ALTER TABLE `{$this->table}`
                ADD COLUMN `{$base}` {$meta['type']} COLLATE {$this->collation} NULL");

            DB::statement("UPDATE `{$this->table}`
                SET `{$base}` = JSON_UNQUOTE(NULLIF(JSON_EXTRACT(`{$base}__json`, '$.en'), CAST('null' AS JSON)))");

            if (! $meta['nullable']) {
                DB::statement("ALTER TABLE `{$this->table}`
                    MODIFY COLUMN `{$base}` {$meta['type']} COLLATE {$this->collation} NOT NULL");
            }

            DB::statement("ALTER TABLE `{$this->table}` DROP COLUMN `{$base}__json`");
        }
    }

    /**
     * `_ne`/`_ko` are always nullable (Nepali starts empty). `_en` inherits the
     * original column's nullability.
     *
     * @param  array{nullable: bool}  $meta
     */
    private function nullabilityFor(array $meta, string $locale): string
    {
        if ($locale !== 'en') {
            return 'NULL';
        }

        return $meta['nullable'] ? 'NULL' : 'NOT NULL';
    }

    /** True when the column exists and is NOT a generated column. */
    private function plainColumnExists(string $column): bool
    {
        $row = DB::selectOne(
            'SELECT EXTRA FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?',
            [$this->table, $column]
        );

        return $row !== null && ! str_contains(strtoupper((string) $row->EXTRA), 'GENERATED');
    }

    private function columnIsJson(string $column): bool
    {
        $row = DB::selectOne(
            'SELECT DATA_TYPE FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?',
            [$this->table, $column]
        );

        return $row !== null && strtolower((string) $row->DATA_TYPE) === 'json';
    }
};
