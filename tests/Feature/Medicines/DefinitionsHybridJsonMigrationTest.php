<?php

namespace Tests\Feature\Medicines;

use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * PROVES THE CONVERSION MIGRATION LOSES NO DATA.
 *
 * `definitions` was created English-only three commits ago and already carries 16
 * seeded rows wherever this branch has been run (and will carry them on NCDA
 * prod). The requirement change makes its four content columns bilingual. So the
 * migration must ALTER that populated table in place — recreating it would drop
 * the rows, and MySQL would report nothing but success.
 *
 * The risk is concentrated in one step no other conversion in this repo has had
 * to take. The other 85 started from `title_en`/`title_ne` and added a free
 * `title` JSON base. Here the plain column IS called `name` — the very name the
 * JSON base needs — so the migration renames it (`CHANGE COLUMN name → name_en`)
 * before adding the base. A rename that went wrong, or a lazy
 * `DROP COLUMN name` + `ADD COLUMN name JSON`, would silently empty the glossary.
 *
 * ## WHY A SCRATCH DATABASE, AND NOT THE TEST SCHEMA
 *
 * The suite wraps every test in a transaction (RefreshTwoDatabases). MySQL has no
 * transactional DDL: the first ALTER would IMPLICITLY COMMIT that transaction, so
 * these 16 rows would survive rollback and leak into every test that ran after
 * this one in the same process — as phantom `definitions` rows, in a class that
 * never seeded any. A test that corrupts its neighbours to prove a point is not
 * worth having.
 *
 * So the round trip runs on its own database (`<db>__migproof`) over its own
 * connection, which `connectionsToTransact()` does not wrap. The DDL commits
 * there and cannot reach the shared test schema. The database is created in
 * setUp and dropped in tearDown, whatever the test does.
 *
 * The table is built by running the REAL create_definitions_table migration —
 * not a hand-written CREATE TABLE that could drift from it and quietly test a
 * schema that no longer exists.
 */
class DefinitionsHybridJsonMigrationTest extends TestCase
{
    /** The connection under test — deliberately NOT transacted by the suite. */
    private const CONNECTION = 'migproof';

    private string $database;

    /** The 16-row English fixture: exactly what the table holds pre-conversion. */
    private const ROWS = [
        ['group' => 'ladder', 'level' => 1, 'name' => 'System', 'explanation' => 'The widest grouping.', 'example' => 'Gastrointestinal system.', 'example_explained' => 'Everything for the gut.', 'sort_order' => 0],
        ['group' => 'ladder', 'level' => 2, 'name' => 'Subsystem', 'explanation' => 'A slice of the system.', 'example' => 'Drugs for Constipation.', 'example_explained' => 'A narrower band.', 'sort_order' => 1],
        ['group' => 'ladder', 'level' => 3, 'name' => 'Therapeutic class', 'explanation' => 'How the drugs work.', 'example' => 'Osmotic laxatives.', 'example_explained' => 'Grouped by mechanism.', 'sort_order' => 2],
        ['group' => 'ladder', 'level' => 4, 'name' => 'Generic', 'explanation' => 'The molecule itself.', 'example' => 'Lactulose.', 'example_explained' => 'The active ingredient.', 'sort_order' => 3],
        ['group' => 'ladder', 'level' => 5, 'name' => 'Brand', 'explanation' => "A company's packaged product.", 'example' => 'Looz.', 'example_explained' => 'What is on the box.', 'sort_order' => 4],

        ['group' => 'other_words', 'level' => null, 'name' => 'Company', 'explanation' => 'Who makes it.', 'example' => 'Magnus Pharma Pvt. Ltd.', 'example_explained' => 'The manufacturer.', 'sort_order' => 0],
        // The duplicate, sense 1 — the hierarchy concept.
        ['group' => 'other_words', 'level' => null, 'name' => 'Indication', 'explanation' => 'A disease, symptom, or condition a generic treats.', 'example' => 'Asthma.', 'example_explained' => 'The thing being treated.', 'sort_order' => 1],
        ['group' => 'other_words', 'level' => null, 'name' => 'Pregnancy category', 'explanation' => 'Safety in pregnancy.', 'example' => 'Category B.', 'example_explained' => 'A safety grade.', 'sort_order' => 2],

        // The duplicate, sense 2 — the medicine's own summary line. Same `name`,
        // different `group`, different meaning. If the migration keys anything on
        // `name`, one of these two disappears.
        ['group' => 'medical_details', 'level' => null, 'name' => 'Indication', 'explanation' => 'The short line on what the medicine is for.', 'example' => 'For relief of asthma and seasonal allergy.', 'example_explained' => 'The summary line.', 'sort_order' => 0],
        ['group' => 'medical_details', 'level' => null, 'name' => 'Contraindication', 'explanation' => 'When not to use it.', 'example' => 'Bowel obstruction.', 'example_explained' => 'A hard no.', 'sort_order' => 1],
        ['group' => 'medical_details', 'level' => null, 'name' => 'Mode of action', 'explanation' => 'How it works.', 'example' => 'Draws water into the bowel.', 'example_explained' => 'The mechanism.', 'sort_order' => 2],
        ['group' => 'medical_details', 'level' => null, 'name' => 'Dose', 'explanation' => 'How much.', 'example' => '15 ml at night.', 'example_explained' => 'The amount.', 'sort_order' => 3],
        ['group' => 'medical_details', 'level' => null, 'name' => 'Administration', 'explanation' => 'How to take it.', 'example' => 'By mouth.', 'example_explained' => 'The route.', 'sort_order' => 4],
        ['group' => 'medical_details', 'level' => null, 'name' => 'Side effect', 'explanation' => 'Unwanted effects.', 'example' => 'Bloating.', 'example_explained' => 'What may go wrong.', 'sort_order' => 5],
        ['group' => 'medical_details', 'level' => null, 'name' => 'Precaution', 'explanation' => 'Take care when…', 'example' => 'Diabetes.', 'example_explained' => 'Extra caution.', 'sort_order' => 6],
        // NULL example/example_explained: the nullable path. JSON_OBJECT('en', NULL)
        // must come back out as SQL NULL, not the literal string "null".
        ['group' => 'medical_details', 'level' => null, 'name' => 'Interaction', 'explanation' => 'Clashes with other drugs.', 'example' => null, 'example_explained' => null, 'sort_order' => 7],
    ];

    protected function setUp(): void
    {
        parent::setUp();

        $this->database = config('database.connections.mysql.database').'__migproof';

        $base = config('database.connections.mysql');

        // A connection with NO default database — used only to create/drop the
        // scratch schema. Separate PDO ⇒ the suite's open transaction on the
        // real test connection is never implicitly committed by this DDL.
        Config::set('database.connections.migproof_root', array_merge($base, ['database' => null]));
        Config::set('database.connections.'.self::CONNECTION, array_merge($base, ['database' => $this->database]));

        DB::purge('migproof_root');
        DB::purge(self::CONNECTION);

        DB::connection('migproof_root')->statement("DROP DATABASE IF EXISTS `{$this->database}`");
        DB::connection('migproof_root')->statement("CREATE DATABASE `{$this->database}`");

        DB::purge(self::CONNECTION);
    }

    protected function tearDown(): void
    {
        DB::purge(self::CONNECTION);
        DB::connection('migproof_root')->statement("DROP DATABASE IF EXISTS `{$this->database}`");
        DB::purge('migproof_root');

        parent::tearDown();
    }

    /**
     * Run a migration file's up()/down() against the scratch connection.
     *
     * The migration objects call the DB/Schema facades with no explicit
     * connection, so the DEFAULT connection is swapped for the duration — which
     * is also how they will run for real under `migrate --database=`.
     */
    private function runMigration(string $file, string $direction): void
    {
        $migration = require database_path('migrations/tenant/'.$file);

        $previous = config('database.default');
        Config::set('database.default', self::CONNECTION);

        try {
            $migration->{$direction}();
        } finally {
            Config::set('database.default', $previous);
        }
    }

    private function createEnglishOnlyTableWithRows(): void
    {
        $this->runMigration('2026_07_14_101500_create_definitions_table.php', 'up');

        DB::connection(self::CONNECTION)->table('definitions')->insert(array_map(
            fn (array $row): array => $row + ['created_at' => now(), 'updated_at' => now()],
            self::ROWS,
        ));
    }

    private function convert(): void
    {
        $this->runMigration('2026_07_14_102000_convert_definitions_to_hybrid_json_i18n.php', 'up');
    }

    private function revert(): void
    {
        $this->runMigration('2026_07_14_102000_convert_definitions_to_hybrid_json_i18n.php', 'down');
    }

    /**
     * The English content of every row, keyed by id, read through whichever
     * column currently holds it.
     *
     * @return array<int, array<string, mixed>>
     */
    private function snapshot(string $nameColumn = 'name_en'): array
    {
        $suffix = $nameColumn === 'name' ? '' : '_en';

        $rows = DB::connection(self::CONNECTION)
            ->table('definitions')
            ->orderBy('id')
            ->get([
                'id', 'group', 'level', 'sort_order',
                'name'.$suffix.' as name',
                'explanation'.$suffix.' as explanation',
                'example'.$suffix.' as example',
                'example_explained'.$suffix.' as example_explained',
            ]);

        return $rows->map(fn ($r): array => (array) $r)->all();
    }

    private function columnType(string $column): ?string
    {
        $row = DB::connection(self::CONNECTION)->selectOne(
            'SELECT DATA_TYPE, EXTRA FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ? AND COLUMN_NAME = ?',
            [$this->database, 'definitions', $column]
        );

        return $row === null ? null : strtolower($row->DATA_TYPE);
    }

    private function isGenerated(string $column): bool
    {
        $row = DB::connection(self::CONNECTION)->selectOne(
            'SELECT EXTRA FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ? AND COLUMN_NAME = ?',
            [$this->database, 'definitions', $column]
        );

        return $row !== null && str_contains(strtoupper((string) $row->EXTRA), 'GENERATED');
    }

    // -------------------------------------------------------------------------

    public function test_the_conversion_preserves_every_row_and_every_character(): void
    {
        $this->createEnglishOnlyTableWithRows();

        // The English-only table, exactly as this branch ships it today.
        $this->assertSame('varchar', $this->columnType('name'));
        $this->assertSame(16, DB::connection(self::CONNECTION)->table('definitions')->count());

        $before = $this->snapshot('name');

        $this->convert();

        // Same rows, same ids, same text — through the new generated columns.
        $this->assertSame(
            16,
            DB::connection(self::CONNECTION)->table('definitions')->count(),
            'The conversion must ALTER the populated table, not recreate it. A dropped-and-recreated '
            .'table reports success and silently ships an empty glossary.',
        );

        $this->assertSame(
            $before,
            $this->snapshot(),
            'Every row must survive the column swap byte-for-byte: same ids, same group/level/sort_order, '
            .'and the same English text now readable through the generated `_en` columns.',
        );
    }

    public function test_the_duplicate_indication_survives_the_migration(): void
    {
        $this->createEnglishOnlyTableWithRows();
        $this->convert();

        $indications = DB::connection(self::CONNECTION)
            ->table('definitions')
            ->where('name_en', 'Indication')
            ->orderBy('id')
            ->get();

        $this->assertCount(
            2,
            $indications,
            '"Indication" is two different terms in two different groups. A migration that keyed '
            .'anything on `name` would merge or drop one of them — silently.',
        );

        $this->assertNotSame(
            $indications[0]->explanation_en,
            $indications[1]->explanation_en,
            'The two senses must keep their two meanings across the swap.',
        );
    }

    public function test_the_schema_is_the_hybrid_json_shape_afterwards(): void
    {
        $this->createEnglishOnlyTableWithRows();
        $this->convert();

        foreach (['name', 'explanation', 'example', 'example_explained'] as $base) {
            $this->assertSame('json', $this->columnType($base), "`{$base}` must become the canonical JSON base.");

            foreach (['en', 'ne', 'ko'] as $locale) {
                $this->assertTrue(
                    $this->isGenerated("{$base}_{$locale}"),
                    "`{$base}_{$locale}` must be a STORED generated column, not a plain one — a plain "
                    .'column would drift out of sync with the JSON base on every write.',
                );
            }
        }

        // The scalars are untouched: they are structure, not prose.
        $this->assertSame('enum', $this->columnType('group'));
        $this->assertSame('tinyint', $this->columnType('level'));
        $this->assertSame('int', $this->columnType('sort_order'));
        $this->assertNull($this->columnType('name_ko_ko'), 'sanity: the helper reports missing columns as null');
    }

    public function test_nepali_starts_empty_and_a_null_example_stays_null(): void
    {
        $this->createEnglishOnlyTableWithRows();
        $this->convert();

        $this->assertSame(
            0,
            DB::connection(self::CONNECTION)->table('definitions')->whereNotNull('name_ne')->count(),
            'The migration must not invent Nepali. It seeds nothing but English.',
        );

        // "Interaction" has no example in the source. JSON_OBJECT('en', NULL)
        // stores {"en": null}; without the NULLIF(..., CAST('null' AS JSON))
        // guard the generated column would read back the literal STRING "null"
        // and the page would print the word null at a pharmacist.
        $interaction = DB::connection(self::CONNECTION)
            ->table('definitions')
            ->where('name_en', 'Interaction')
            ->first();

        $this->assertNull($interaction->example_en, 'A NULL example must stay SQL NULL, not become the string "null".');
        $this->assertNull($interaction->example_explained_en);
    }

    public function test_the_migration_is_reversible_and_re_runnable(): void
    {
        $this->createEnglishOnlyTableWithRows();

        $original = $this->snapshot('name');

        $this->convert();
        $afterUp = $this->snapshot();

        // down() → back to the English-only scalar schema, rows intact.
        $this->revert();

        $this->assertSame('varchar', $this->columnType('name'), 'down() must restore the scalar `name` column.');
        $this->assertFalse($this->isGenerated('name'));
        $this->assertNull($this->columnType('name_en'), 'down() must remove the generated columns.');
        $this->assertSame(
            $original,
            $this->snapshot('name'),
            'down() must carry the English text back into the scalar columns — no row, and no character, lost.',
        );

        // …and up() again on the reverted table reproduces the converted state
        // exactly. This is also the resumability path: a migration that half-ran
        // and was retried must converge, not die on its own leftovers.
        $this->convert();

        $this->assertSame($afterUp, $this->snapshot());
        $this->assertSame('json', $this->columnType('name'));

        // Truly idempotent: running up() on an ALREADY-converted table is a no-op,
        // not an error and not a data change.
        $this->convert();

        $this->assertSame($afterUp, $this->snapshot());
        $this->assertSame(16, DB::connection(self::CONNECTION)->table('definitions')->count());
    }
}
