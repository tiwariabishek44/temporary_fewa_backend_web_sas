<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * generics.therapeutic_id (scalar FK) -> generic_therapeutic (pivot).
 *
 * DIMS gives every generic a `therapeutic_ids[]` ARRAY, not a single class:
 * of 1,853 generics, 291 carry 2-5 therapeutic classes and 212 carry none.
 * A single FK physically cannot hold that, so the scalar column is replaced by
 * a pivot carrying an `is_primary` flag.
 *
 * Order matters and is not negotiable:
 *   1. create the pivot
 *   2. BACKFILL one row per existing generics.therapeutic_id, is_primary = true
 *   3. only then drop the scalar column (FK + index first — MySQL refuses
 *      otherwise)
 *
 * The backfill runs before the drop so no pre-existing classification is lost.
 * down() reverses it: it restores the scalar column from the is_primary row.
 * A generic with several classes collapses back to its primary one on rollback
 * — that is inherent to the old shape, and is why the forward direction is the
 * one we care about.
 *
 * ── EVERY STEP IS RE-RUNNABLE, and that is load-bearing ──
 *
 * MySQL has no transactional DDL. `Schema::create` COMMITS. So if any later step
 * throws, the table is already there while the migration row was never written — and
 * a plain `Schema::create` would then fail with `1050 Table 'generic_therapeutic'
 * already exists` on EVERY subsequent `php artisan migrate`, forever. `migrate:rollback`
 * cannot rescue it either: this migration was never recorded, so its down() never runs.
 * Recovery would need hand-written SQL against a production tenant DB.
 *
 * That is not hypothetical. `tenants:migrate` sweeps 28 tenant databases during a
 * deploy; a lock-wait timeout, a deadlock, or a dropped connection anywhere in that
 * sweep lands exactly there. So every step guards itself and up() can be re-entered
 * from ANY partial state:
 *
 *   - create      → skipped when the table already exists
 *   - constraints → added separately and idempotently. `Schema::create` compiles to a
 *                   CREATE TABLE plus one ALTER per key, each committed on its own, so
 *                   a crash mid-burst leaves a table that passes hasTable() but has NO
 *                   unique index — which would then silently let the backfill duplicate.
 *                   Repaired here rather than dropped: never destroy a table you did not
 *                   provably create.
 *   - backfill    → insertOrIgnore against generic_therapeutic_unique, so rows a
 *                   half-finished previous run already wrote are not re-inserted
 *   - backfill    → skips generics whose therapeutic_id points at a therapeutic that
 *                   does not exist. The SET NULL FK means orphans should be impossible,
 *                   but tenant-schema.sql opens with SET FOREIGN_KEY_CHECKS=0, so a
 *                   restore can plant them — and one orphan in the bulk insert is a 1452
 *                   that bricks the tenant by the route above.
 *   - drop FK/idx → resolved from information_schema by their real names, so a re-run
 *                   does not trip 1091 "Can't DROP ...; check that it exists"
 *   - drop column → already guarded by hasColumn
 */
return new class extends Migration
{
    private const PIVOT = 'generic_therapeutic';

    public function up(): void
    {
        // 1. Create the pivot — unless a previous, half-finished run already did.
        if (! Schema::hasTable(self::PIVOT)) {
            Schema::create(self::PIVOT, function (Blueprint $table) {
                $table->id();
                $table->foreignId('generic_id')->constrained('generics')->cascadeOnDelete();
                $table->foreignId('therapeutic_id')->constrained('therapeutics')->cascadeOnDelete();
                $table->boolean('is_primary')->default(false);
                $table->timestamps();

                $table->unique(['generic_id', 'therapeutic_id'], 'generic_therapeutic_unique');
                $table->index(['therapeutic_id', 'is_primary']);
            });
        }

        // 1b. …and make sure it is COMPLETE, whether we just made it or inherited it
        //     half-built from a crashed run. The unique key in particular is what the
        //     backfill's insertOrIgnore relies on to stay idempotent.
        $this->ensurePivotConstraints();

        // 2. Backfill BEFORE the column disappears.
        if (Schema::hasColumn('generics', 'therapeutic_id')) {
            $now = now();

            DB::table('generics')
                ->whereNotNull('therapeutic_id')
                // Orphans would 1452 the bulk insert and brick the tenant. Skip them.
                ->whereIn('therapeutic_id', DB::table('therapeutics')->select('id'))
                ->orderBy('id')
                ->select('id', 'therapeutic_id')
                ->chunk(500, function ($rows) use ($now) {
                    $payload = [];

                    foreach ($rows as $row) {
                        $payload[] = [
                            'generic_id'     => $row->id,
                            'therapeutic_id' => $row->therapeutic_id,
                            'is_primary'     => true,
                            'created_at'     => $now,
                            'updated_at'     => $now,
                        ];
                    }

                    if ($payload !== []) {
                        // insertOrIgnore, not insert: re-entry after a partial run must
                        // not 1062 on generic_therapeutic_unique. Orphans are already
                        // excluded above, so this is not masking FK errors.
                        DB::table(self::PIVOT)->insertOrIgnore($payload);
                    }
                });

            // 3. Drop the scalar column: FK, then index, then the column itself.
            $this->dropForeignIfExists('generics', 'therapeutic_id');
            $this->dropIndexIfExists('generics', 'therapeutic_id');

            Schema::table('generics', function (Blueprint $table) {
                $table->dropColumn('therapeutic_id');
            });
        }
    }

    public function down(): void
    {
        if (! Schema::hasColumn('generics', 'therapeutic_id')) {
            Schema::table('generics', function (Blueprint $table) {
                $table->foreignId('therapeutic_id')->nullable()->after('slug')
                    ->constrained('therapeutics')->nullOnDelete();
                $table->index('therapeutic_id');
            });

            // Restore the scalar from the primary pivot row.
            if (Schema::hasTable(self::PIVOT)) {
                DB::table(self::PIVOT)
                    ->where('is_primary', true)
                    ->orderBy('generic_id')
                    ->select('generic_id', 'therapeutic_id')
                    ->chunk(500, function ($rows) {
                        foreach ($rows as $row) {
                            DB::table('generics')
                                ->where('id', $row->generic_id)
                                ->update(['therapeutic_id' => $row->therapeutic_id]);
                        }
                    });
            }
        }

        Schema::dropIfExists(self::PIVOT);
    }

    // ------------------------------------------------------------------ guards

    /** Add any key the pivot is missing. No-op on a table that was created cleanly. */
    private function ensurePivotConstraints(): void
    {
        if (! $this->hasIndexOn(self::PIVOT, ['generic_id', 'therapeutic_id'], unique: true)) {
            Schema::table(self::PIVOT, function (Blueprint $table) {
                $table->unique(['generic_id', 'therapeutic_id'], 'generic_therapeutic_unique');
            });
        }

        if (! $this->hasIndexOn(self::PIVOT, ['therapeutic_id', 'is_primary'])) {
            Schema::table(self::PIVOT, function (Blueprint $table) {
                $table->index(['therapeutic_id', 'is_primary']);
            });
        }

        foreach (['generic_id' => 'generics', 'therapeutic_id' => 'therapeutics'] as $column => $target) {
            if ($this->hasForeignKeyOn(self::PIVOT, $column)) {
                continue;
            }

            Schema::table(self::PIVOT, function (Blueprint $table) use ($column, $target) {
                $table->foreign($column)->references('id')->on($target)->cascadeOnDelete();
            });
        }
    }

    /**
     * Drop whatever foreign key currently sits on $column, by its real name.
     *
     * `dropForeign([$column])` guesses the conventional name and throws 1091 if it is
     * not there — exactly what a re-run after a crash between the FK drop and the
     * index drop would hit.
     */
    private function dropForeignIfExists(string $table, string $column): void
    {
        foreach (Schema::getForeignKeys($table) as $foreignKey) {
            if ($foreignKey['columns'] === [$column]) {
                Schema::table($table, function (Blueprint $blueprint) use ($foreignKey) {
                    $blueprint->dropForeign($foreignKey['name']);
                });
            }
        }
    }

    /**
     * Drop the plain single-column index on $column, if one is still there.
     *
     * MySQL auto-creates an index to back a foreign key, so `generics` can carry both
     * `generics_therapeutic_id_foreign` and `generics_therapeutic_id_index`. Dropping
     * the FK may take one of them with it; this clears whatever survives. Primary and
     * unique keys are left alone — neither belongs to this migration.
     */
    private function dropIndexIfExists(string $table, string $column): void
    {
        foreach (Schema::getIndexes($table) as $index) {
            $isPlainSingleColumn = $index['columns'] === [$column]
                && ! ($index['primary'] ?? false)
                && ! ($index['unique'] ?? false);

            if ($isPlainSingleColumn) {
                Schema::table($table, function (Blueprint $blueprint) use ($index) {
                    $blueprint->dropIndex($index['name']);
                });
            }
        }
    }

    /** @param  array<int,string>  $columns */
    private function hasIndexOn(string $table, array $columns, bool $unique = false): bool
    {
        foreach (Schema::getIndexes($table) as $index) {
            if ($index['columns'] === $columns && (bool) ($index['unique'] ?? false) === $unique) {
                return true;
            }
        }

        return false;
    }

    private function hasForeignKeyOn(string $table, string $column): bool
    {
        foreach (Schema::getForeignKeys($table) as $foreignKey) {
            if ($foreignKey['columns'] === [$column]) {
                return true;
            }
        }

        return false;
    }
};
