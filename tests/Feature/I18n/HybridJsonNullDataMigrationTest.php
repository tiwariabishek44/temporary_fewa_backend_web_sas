<?php

namespace Tests\Feature\I18n;

use App\Models\News;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * BUG 1 regression — JSON present-null key must NOT surface as the literal
 * string 'null' in the STORED generated suffix columns.
 *
 * The per-table hybrid suites all run their migration on an EMPTY table (a
 * fresh DB) and then write via the model, whose `normalizeTranslatableMap()`
 * strips null-valued keys — so they STRUCTURALLY cannot catch the production
 * failure mode: a real migration backfilling `JSON_OBJECT('en', x_en, 'ne',
 * x_ne)` over rows whose `x_ne` is SQL NULL writes a PRESENT-but-null JSON key
 * `{"en":"…","ne":null}`, and the pilot's generated expression
 * `JSON_UNQUOTE(JSON_EXTRACT(base,'$.ne'))` turns that into the 4-char string
 * `'null'` (verified on MySQL 9.6) — breaking the `_ne ? _ne : _en` fallback
 * and byte-parity.
 *
 * These tests bypass the model (raw query-builder / raw SQL, exactly like a
 * production migration or a raw writer) to reproduce the present-null key, and
 * assert the canonical null-safe generated expression yields SQL NULL.
 */
class HybridJsonNullDataMigrationTest extends TestCase
{
    use RefreshDatabase;
    use RequiresIsolatedI18nDatabase;

    protected function setUp(): void
    {
        $this->guardIsolatedI18nDatabase();
        parent::setUp();
    }

    /**
     * A row whose JSON base carries a PRESENT-but-null secondary-locale key
     * (exactly what `JSON_OBJECT('en', x_en, 'ne', NULL)` produces during a
     * production backfill) must read SQL NULL from the generated `_ne` column,
     * never the string 'null'. Written via raw SQL to bypass the trait.
     */
    public function test_present_null_secondary_locale_reads_sql_null_not_string_null(): void
    {
        // Simulate the production backfill's output directly at the DB level:
        // a present-but-null `ne` key. This is what the model's null-stripping
        // write path is NOT involved in (raw writer / migration UPDATE).
        DB::statement(
            "INSERT INTO news (title, slug, publish_status, created_at, updated_at)
             VALUES (JSON_OBJECT('en', 'English only', 'ne', NULL), ?, 'published', NOW(), NOW())",
            ['null-safe-news']
        );

        $row = DB::selectOne(
            'SELECT title_en, title_ne, (title_ne IS NULL) AS ne_is_sql_null
             FROM news WHERE slug = ?',
            ['null-safe-news']
        );

        $this->assertSame('English only', $row->title_en);
        // The core assertion: SQL NULL, not the literal 4-char string 'null'.
        $this->assertSame(1, (int) $row->ne_is_sql_null, 'title_ne must be SQL NULL');
        $this->assertNotSame('null', $row->title_ne);
        $this->assertNull($row->title_ne);

        // And the model-level fallback works: localized('title') under `ne`
        // must fall back to the `en` value, not render "null".
        $news = News::query()->where('slug', 'null-safe-news')->firstOrFail();
        App::setLocale('ne');
        $this->assertSame('English only', $news->localized('title'));
    }

    /**
     * The backfill SQL itself must STRIP null-valued keys (belt-and-suspenders):
     * `JSON_MERGE_PATCH(JSON_OBJECT(), JSON_OBJECT('en', x, 'ne', NULL))` yields
     * `{"en":x}` (no `ne` key), whereas the naive `JSON_OBJECT(...)` keeps a
     * present-null key. An ABSENT key extracts to SQL NULL — the correct legacy
     * semantic.
     */
    public function test_backfill_expression_strips_null_valued_keys(): void
    {
        $row = DB::selectOne(
            "SELECT
                JSON_MERGE_PATCH(JSON_OBJECT(), JSON_OBJECT('en', 'X', 'ne', NULL)) AS stripped,
                JSON_OBJECT('en', 'X', 'ne', NULL) AS naive"
        );

        // Canonical backfill omits the null key entirely.
        $this->assertFalse(
            array_key_exists('ne', json_decode($row->stripped, true)),
            'JSON_MERGE_PATCH backfill must drop the null ne key'
        );
        $this->assertSame(['en' => 'X'], json_decode($row->stripped, true));

        // The naive JSON_OBJECT form keeps the present-null key (the bug source).
        $this->assertTrue(array_key_exists('ne', json_decode($row->naive, true)));
        $this->assertNull(json_decode($row->naive, true)['ne']);
    }

    /**
     * Structural sweep across ALL converted tables: every STORED generated
     * suffix column must use a null-safe extract expression (canonical
     * `json_unquote(nullif(json_extract(...), cast('null' as json)))`), so NO
     * converted table can ever materialise the literal string 'null'. This is
     * the assertion the per-table suites could not make (each only saw its own
     * table on a fresh DB).
     */
    public function test_no_converted_table_uses_a_null_unsafe_generated_expression(): void
    {
        // Scope to the hybrid i18n suffix columns: STORED generated columns
        // that derive from a JSON base via json_extract (excludes unrelated
        // DEFAULT_GENERATED timestamp columns elsewhere in the schema).
        $generated = DB::select(
            "SELECT TABLE_NAME, COLUMN_NAME, LOWER(GENERATION_EXPRESSION) AS expr
             FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE()
               AND EXTRA LIKE '%GENERATED%'
               AND GENERATION_EXPRESSION LIKE '%json_extract%'"
        );

        $this->assertNotEmpty($generated, 'expected hybrid i18n STORED generated columns to exist');

        $offenders = [];
        foreach ($generated as $col) {
            // Null-safe iff the expression guards the JSON null via nullif(...)
            // against a JSON 'null' cast, or the equivalent json_type() check.
            $nullSafe = str_contains($col->expr, 'nullif')
                || str_contains($col->expr, 'json_type');

            if (! $nullSafe) {
                $offenders[] = "{$col->TABLE_NAME}.{$col->COLUMN_NAME} => {$col->expr}";
            }
        }

        $this->assertSame([], $offenders, "Null-unsafe generated columns found:\n".implode("\n", $offenders));
    }
}
