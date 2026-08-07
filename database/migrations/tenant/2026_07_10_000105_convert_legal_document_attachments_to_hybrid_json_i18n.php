<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * P3 hybrid JSON i18n — `legal_document_attachments` (Batch C4).
 *
 * Converts the single translatable base `caption` (originally `caption_en` /
 * `caption_ne`, VARCHAR(200) COLLATE utf8mb4_unicode_ci) to the hybrid model:
 *   - `caption` JSON column becomes the canonical source of truth;
 *   - `caption_en` / `caption_ne` become STORED generated columns derived from
 *     the JSON (existing reads / API keys / tests keep working);
 *   - `caption_ko` is added as the third generated slot.
 *
 * This table carries NO index on the suffix columns (only the parent-FK +
 * order composite and the file_id FK), so there is nothing to re-add in step 4.
 *
 * Idempotent / resumable (FIX 6): every step is guarded by column existence.
 * Null-safe extract (BUG-1): the generated column collapses a PRESENT-but-null
 * JSON key to SQL NULL via NULLIF(..., CAST('null' AS JSON)); the backfill
 * strips null keys via JSON_MERGE_PATCH so an absent key extracts to SQL NULL.
 * Collation detected from the live schema: utf8mb4_unicode_ci (FIX 4).
 */
return new class extends Migration
{
    private string $table = 'legal_document_attachments';

    private string $base = 'caption';

    private string $type = 'VARCHAR(200)';

    private string $collation = 'utf8mb4_unicode_ci';

    /** True when the original `{base}_en` column was NOT NULL. */
    private bool $enNotNull = false;

    public function up(): void
    {
        if (! Schema::hasTable($this->table)) {
            return;
        }

        $base = $this->base;

        // 1. Add the canonical JSON column (idempotent).
        if (! Schema::hasColumn($this->table, $base)) {
            DB::statement("ALTER TABLE `{$this->table}` ADD COLUMN `{$base}` JSON NULL");
        }

        // 2. While the suffix columns are still PLAIN, backfill the JSON (strip
        //    null keys) then drop the plain columns.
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

        // 3. Add the STORED generated columns (idempotent). Preserve the original
        //    NOT NULL contract on `{base}_en` only where it existed.
        $col = "{$this->type} COLLATE {$this->collation}";

        foreach (['en', 'ne', 'ko'] as $locale) {
            $column = "{$base}_{$locale}";

            if (Schema::hasColumn($this->table, $column)) {
                continue;
            }

            $nullability = ($locale === 'en' && $this->enNotNull) ? 'NOT NULL' : 'NULL';

            DB::statement("ALTER TABLE `{$this->table}`
                ADD COLUMN `{$column}` {$col}
                    GENERATED ALWAYS AS (JSON_UNQUOTE(NULLIF(JSON_EXTRACT(`{$base}`, '$.{$locale}'), CAST('null' AS JSON)))) STORED {$nullability}");
        }

        // 4. No suffix indexes existed on this table — nothing to re-add.
    }

    public function down(): void
    {
        if (! Schema::hasTable($this->table) || ! Schema::hasColumn($this->table, $this->base)) {
            return;
        }

        $base = $this->base;

        // Reverse step 3: drop the generated columns (incl. the _ko slot).
        foreach (['en', 'ne', 'ko'] as $locale) {
            $column = "{$base}_{$locale}";
            if (Schema::hasColumn($this->table, $column)) {
                DB::statement("ALTER TABLE `{$this->table}` DROP COLUMN `{$column}`");
            }
        }

        // Restore the plain suffix columns as NULLABLE first (so ADD COLUMN
        // succeeds on a populated table), then backfill from the JSON with the
        // same null-safe extract as up(), then restore the original NOT NULL.
        $col = "{$this->type} COLLATE {$this->collation}";

        foreach (['en', 'ne'] as $locale) {
            $column = "{$base}_{$locale}";
            if (! Schema::hasColumn($this->table, $column)) {
                DB::statement("ALTER TABLE `{$this->table}` ADD COLUMN `{$column}` {$col} NULL");
            }
        }

        DB::statement("UPDATE `{$this->table}` SET
            `{$base}_en` = JSON_UNQUOTE(NULLIF(JSON_EXTRACT(`{$base}`, '$.en'), CAST('null' AS JSON))),
            `{$base}_ne` = JSON_UNQUOTE(NULLIF(JSON_EXTRACT(`{$base}`, '$.ne'), CAST('null' AS JSON)))");

        if ($this->enNotNull) {
            DB::statement("ALTER TABLE `{$this->table}`
                MODIFY COLUMN `{$base}_en` {$this->type} COLLATE {$this->collation} NOT NULL");
        }

        // Reverse step 1: drop the JSON column.
        if (Schema::hasColumn($this->table, $base)) {
            DB::statement("ALTER TABLE `{$this->table}` DROP COLUMN `{$base}`");
        }
    }

    /** True when the column exists AND is a plain (non-generated) column. */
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
