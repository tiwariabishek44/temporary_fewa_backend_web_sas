<?php

namespace Tests\Feature\Migrations;

use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * Exercises the REAL migration, not a re-implementation of it.
 *
 * The dangerous moment in this whole track is the instant `generics.therapeutic_id`
 * is dropped: if the backfill misses a row, that generic's classification is gone
 * with no way to recover it. So this rewinds the migration (down() puts the scalar
 * column back), seeds generics that carry a scalar therapeutic_id — including a
 * NULL one — then rolls it forward again (up()) and proves every non-null scalar
 * became exactly one is_primary pivot row.
 *
 * Note: MySQL implicitly COMMITs on DDL, so the RefreshDatabase transaction cannot
 * roll this test back. Everything it writes is therefore cleaned up by hand, and
 * the schema is asserted back to its final (post-up) shape at the end.
 */
class GenericTherapeuticBackfillTest extends TestCase
{
    use RefreshDatabase;

    private const MIGRATION = 'database/migrations/tenant/2026_07_14_110200_create_generic_therapeutic_table.php';

    private function migration(): Migration
    {
        return require base_path(self::MIGRATION);
    }

    public function test_the_backfill_preserves_every_existing_therapeutic_id_as_primary(): void
    {
        $migration = $this->migration();

        $systemicId = null;
        $therapeuticIds = [];
        $genericIds = [];

        try {
            // ---- rewind to the pre-pivot world -----------------------------
            $migration->down();

            $this->assertTrue(
                Schema::hasColumn('generics', 'therapeutic_id'),
                'down() must restore the scalar column, otherwise this test proves nothing.',
            );
            $this->assertFalse(Schema::hasTable('generic_therapeutic'));

            // ---- seed the state the real tenant DB is in today --------------
            $systemicId = DB::table('systemics')->insertGetId([
                'name' => 'BF Sys', 'slug' => 'bf-sys', 'is_active' => true, 'sort_order' => 0,
                'created_at' => now(), 'updated_at' => now(),
            ]);

            foreach (['BF Analgesic', 'BF Antacid', 'BF Diuretic'] as $name) {
                $therapeuticIds[$name] = DB::table('therapeutics')->insertGetId([
                    'name' => $name, 'slug' => \Illuminate\Support\Str::slug($name),
                    'systemic_id' => $systemicId, 'is_active' => true, 'sort_order' => 0,
                    'created_at' => now(), 'updated_at' => now(),
                ]);
            }

            // Three classified generics + one deliberately unclassified (NULL).
            $seed = [
                'BF Paracetamol' => $therapeuticIds['BF Analgesic'],
                'BF Omeprazole'  => $therapeuticIds['BF Antacid'],
                'BF Furosemide'  => $therapeuticIds['BF Diuretic'],
                'BF Unclassed'   => null,
            ];

            foreach ($seed as $name => $therapeuticId) {
                $genericIds[$name] = DB::table('generics')->insertGetId([
                    'name' => $name, 'slug' => \Illuminate\Support\Str::slug($name),
                    'therapeutic_id' => $therapeuticId,
                    'is_active' => true, 'created_at' => now(), 'updated_at' => now(),
                ]);
            }

            // ---- roll forward: create pivot, backfill, drop the column ------
            $migration->up();

            $this->assertFalse(
                Schema::hasColumn('generics', 'therapeutic_id'),
                'up() must drop the scalar column.',
            );
            $this->assertTrue(Schema::hasTable('generic_therapeutic'));

            // ---- every non-null scalar survived, as primary -----------------
            foreach ($seed as $name => $expectedTherapeuticId) {
                $genericId = $genericIds[$name];

                $rows = DB::table('generic_therapeutic')->where('generic_id', $genericId)->get();

                if ($expectedTherapeuticId === null) {
                    $this->assertCount(0, $rows, "'{$name}' had no class; it must not gain one.");

                    continue;
                }

                $this->assertCount(1, $rows, "'{$name}' must have exactly one pivot row after backfill.");
                $this->assertSame($expectedTherapeuticId, (int) $rows[0]->therapeutic_id, "'{$name}' kept the wrong class.");
                $this->assertTrue((bool) $rows[0]->is_primary, "'{$name}' must be backfilled as PRIMARY.");
            }

            // No row was invented for a generic that never had a class.
            $this->assertSame(
                3,
                DB::table('generic_therapeutic')->whereIn('generic_id', array_values($genericIds))->count(),
            );

            // And the model layer reads it back.
            $paracetamol = \App\Models\Generic::query()->find($genericIds['BF Paracetamol']);
            $this->assertSame('BF Analgesic', $paracetamol->primaryTherapeutic->name);
            $this->assertCount(1, $paracetamol->therapeutics);
        } finally {
            // DDL committed; undo the data by hand.
            if ($genericIds !== []) {
                DB::table('generic_therapeutic')->whereIn('generic_id', array_values($genericIds))->delete();
                DB::table('generics')->whereIn('id', array_values($genericIds))->delete();
            }

            if ($therapeuticIds !== []) {
                DB::table('therapeutics')->whereIn('id', array_values($therapeuticIds))->delete();
            }

            if ($systemicId !== null) {
                DB::table('systemics')->where('id', $systemicId)->delete();
            }
        }

        // Leave the schema exactly as the rest of the suite expects to find it.
        $this->assertTrue(Schema::hasTable('generic_therapeutic'));
        $this->assertFalse(Schema::hasColumn('generics', 'therapeutic_id'));
    }

    // ------------------------------------------------------- restartability
    //
    // MySQL has no transactional DDL: Schema::create COMMITS. So a failure anywhere
    // after it leaves `generic_therapeutic` existing while the migrations row was
    // never written. An unguarded up() then throws 1050 "Table already exists" on
    // EVERY later `php artisan migrate`, forever — and `migrate:rollback` cannot help,
    // because this migration was never recorded, so its down() never runs. Recovery
    // means hand-written SQL against a production tenant DB.
    //
    // These three tests each drive the REAL migration into a half-applied state and
    // then re-run the REAL migration on top of it. All three fail with 1050 (or 1452)
    // against an unguarded up().

    /**
     * The crash the reviewer triggered: an orphan generics.therapeutic_id.
     *
     * The SET NULL FK means orphans should be impossible — but tenant-schema.sql opens
     * with `SET FOREIGN_KEY_CHECKS=0`, so a restore can plant them. One orphan in the
     * bulk insert is a 1452, and a 1452 after the (committed) Schema::create is exactly
     * the dead end above.
     */
    public function test_an_orphan_therapeutic_id_does_not_brick_the_migration(): void
    {
        $migration = $this->migration();
        $seed = null;

        try {
            $migration->down();
            $seed = $this->seedPrePivotWorld();

            // FOREIGN_KEY_CHECKS=0 is how tenant-schema.sql loads, so this is how an
            // orphan gets into a real tenant DB in the first place.
            DB::statement('SET FOREIGN_KEY_CHECKS=0');
            $orphanId = DB::table('generics')->insertGetId([
                'name' => 'BF Orphan', 'slug' => 'bf-orphan',
                'therapeutic_id' => 987654321,   // points at nothing
                'is_active' => true, 'created_at' => now(), 'updated_at' => now(),
            ]);
            DB::statement('SET FOREIGN_KEY_CHECKS=1');

            $seed['generics']['BF Orphan'] = $orphanId;

            // Must not throw. (Unguarded: SQLSTATE[23000] 1452 on the bulk insert.)
            $migration->up();

            $this->assertFalse(Schema::hasColumn('generics', 'therapeutic_id'), 'up() must still complete.');

            $this->assertSame(
                0,
                DB::table('generic_therapeutic')->where('generic_id', $orphanId)->count(),
                'The orphan points at no therapeutic, so it can gain no pivot row.',
            );

            // …and the healthy rows around it were still backfilled.
            $this->assertSame(3, $this->pivotRowsFor($seed));
        } finally {
            DB::statement('SET FOREIGN_KEY_CHECKS=1');
            $this->cleanup($seed);
        }
    }

    /**
     * Killed between the CREATE and the backfill.
     *
     * `Schema::create` compiles to a CREATE TABLE plus one ALTER per key, each committed
     * separately, so this also leaves the table without its unique index — a table that
     * passes hasTable() but would silently let the backfill duplicate. up() has to
     * repair that, not just tolerate it.
     */
    public function test_up_is_restartable_after_a_crash_between_the_create_and_the_backfill(): void
    {
        $seed = null;

        try {
            $this->migration()->down();
            $seed = $this->seedPrePivotWorld();

            // ---- crash the instant the CREATE TABLE has committed ---------------
            $this->crashAfterSqlContaining('create table `generic_therapeutic`');

            try {
                $this->migration()->up();
                $this->fail('The injected crash did not fire — this test would prove nothing.');
            } catch (RuntimeException $e) {
                $this->assertStringContainsString('simulated mid-flight failure', $e->getMessage());
            } finally {
                $this->stopCrashing();
            }

            // The half-applied state the tenant DB is now stuck in.
            $this->assertTrue(Schema::hasTable('generic_therapeutic'), 'The CREATE committed — DDL is not transactional.');
            $this->assertTrue(Schema::hasColumn('generics', 'therapeutic_id'), 'Nothing after the create ran.');
            $this->assertSame(0, DB::table('generic_therapeutic')->count());

            // ---- re-run: this is the whole point --------------------------------
            // Unguarded, this throws SQLSTATE[42S01] 1050 "Table 'generic_therapeutic'
            // already exists" — and would keep throwing it forever.
            $this->migration()->up();

            $this->assertFalse(Schema::hasColumn('generics', 'therapeutic_id'), 'The re-run must complete the migration.');
            $this->assertSame(3, $this->pivotRowsFor($seed), 'and backfill every classified generic exactly once.');

            // The repaired table is a COMPLETE one, not a stump: the unique key that
            // keeps the backfill idempotent is present, and so are both FKs.
            $this->assertTrue($this->hasUniqueOn('generic_therapeutic', ['generic_id', 'therapeutic_id']));
            $this->assertEqualsCanonicalizing(
                [['generic_id'], ['therapeutic_id']],
                array_map(
                    fn (array $fk) => $fk['columns'],
                    Schema::getForeignKeys('generic_therapeutic'),
                ),
            );
        } finally {
            $this->stopCrashing();
            $this->cleanup($seed);
        }
    }

    /**
     * Killed midway through the backfill, after the first chunk of pivot rows landed.
     *
     * This is the likeliest real crash: the backfill is the long part, and it is where
     * a lock-wait timeout or a dropped connection during a 28-tenant `tenants:migrate`
     * sweep would hit. Re-entry must not 1050 on the table NOR 1062 on the rows the
     * dead run already wrote.
     */
    public function test_up_is_restartable_after_a_crash_midway_through_the_backfill(): void
    {
        $seed = null;

        try {
            $this->migration()->down();
            $seed = $this->seedPrePivotWorld();

            // ---- crash once the first backfill insert has committed --------------
            // Matches both `insert into` and `insert ignore into`.
            $this->crashAfterSqlContaining('into `generic_therapeutic`');

            try {
                $this->migration()->up();
                $this->fail('The injected crash did not fire — this test would prove nothing.');
            } catch (RuntimeException $e) {
                $this->assertStringContainsString('simulated mid-flight failure', $e->getMessage());
            } finally {
                $this->stopCrashing();
            }

            $this->assertTrue(Schema::hasTable('generic_therapeutic'));
            $this->assertTrue(Schema::hasColumn('generics', 'therapeutic_id'), 'The drop never ran.');
            $this->assertSame(3, $this->pivotRowsFor($seed), 'The insert committed before the crash.');

            // ---- re-run on top of the rows the dead run already wrote ------------
            $this->migration()->up();

            $this->assertFalse(Schema::hasColumn('generics', 'therapeutic_id'));

            // Exactly-once. Not doubled, and not a 1062.
            $this->assertSame(3, $this->pivotRowsFor($seed), 'The backfill must not re-insert what is already there.');

            foreach (['BF Paracetamol', 'BF Omeprazole', 'BF Furosemide'] as $name) {
                $this->assertSame(
                    1,
                    DB::table('generic_therapeutic')->where('generic_id', $seed['generics'][$name])->count(),
                    "'{$name}' must end with exactly one pivot row, not two.",
                );
            }
        } finally {
            $this->stopCrashing();
            $this->cleanup($seed);
        }
    }

    // ------------------------------------------------------------------ helpers

    /**
     * Seeds the shape a real tenant DB is in before this migration: generics carrying
     * a scalar therapeutic_id, one of them deliberately NULL.
     *
     * @return array{systemic:int,therapeutics:array<string,int>,generics:array<string,int>}
     */
    private function seedPrePivotWorld(): array
    {
        $systemicId = DB::table('systemics')->insertGetId([
            'name' => 'BF Sys', 'slug' => 'bf-sys', 'is_active' => true, 'sort_order' => 0,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $therapeutics = [];

        foreach (['BF Analgesic', 'BF Antacid', 'BF Diuretic'] as $name) {
            $therapeutics[$name] = DB::table('therapeutics')->insertGetId([
                'name' => $name, 'slug' => Str::slug($name),
                'systemic_id' => $systemicId, 'is_active' => true, 'sort_order' => 0,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        $generics = [];

        $seed = [
            'BF Paracetamol' => $therapeutics['BF Analgesic'],
            'BF Omeprazole'  => $therapeutics['BF Antacid'],
            'BF Furosemide'  => $therapeutics['BF Diuretic'],
            'BF Unclassed'   => null,
        ];

        foreach ($seed as $name => $therapeuticId) {
            $generics[$name] = DB::table('generics')->insertGetId([
                'name' => $name, 'slug' => Str::slug($name),
                'therapeutic_id' => $therapeuticId,
                'is_active' => true, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        return ['systemic' => $systemicId, 'therapeutics' => $therapeutics, 'generics' => $generics];
    }

    private function pivotRowsFor(?array $seed): int
    {
        if ($seed === null) {
            return 0;
        }

        return DB::table('generic_therapeutic')
            ->whereIn('generic_id', array_values($seed['generics']))
            ->count();
    }

    /** DDL committed; RefreshDatabase's transaction cannot undo it. Undo the data by hand. */
    private function cleanup(?array $seed): void
    {
        if ($seed === null) {
            return;
        }

        if (Schema::hasTable('generic_therapeutic')) {
            DB::table('generic_therapeutic')->whereIn('generic_id', array_values($seed['generics']))->delete();
        }

        DB::table('generics')->whereIn('id', array_values($seed['generics']))->delete();
        DB::table('therapeutics')->whereIn('id', array_values($seed['therapeutics']))->delete();
        DB::table('systemics')->where('id', $seed['systemic'])->delete();

        // The suite's other tests expect the post-up schema.
        if (Schema::hasColumn('generics', 'therapeutic_id') || ! Schema::hasTable('generic_therapeutic')) {
            $this->migration()->up();
        }
    }

    /**
     * Injects a genuine mid-flight failure: the listener fires AFTER the statement has
     * executed and committed, so this reproduces "the write landed, then the process
     * died" — a lock-wait timeout, a deadlock, a dropped connection. Exactly the class
     * of failure a 28-tenant `tenants:migrate` sweep can hit.
     */
    private function crashAfterSqlContaining(string $fragment): void
    {
        DB::listen(function (QueryExecuted $query) use ($fragment) {
            if (str_contains(strtolower($query->sql), strtolower($fragment))) {
                throw new RuntimeException("simulated mid-flight failure after: {$fragment}");
            }
        });
    }

    private function stopCrashing(): void
    {
        Event::forget(QueryExecuted::class);
    }

    /** @param  array<int,string>  $columns */
    private function hasUniqueOn(string $table, array $columns): bool
    {
        foreach (Schema::getIndexes($table) as $index) {
            if ($index['columns'] === $columns && ($index['unique'] ?? false)) {
                return true;
            }
        }

        return false;
    }
}
