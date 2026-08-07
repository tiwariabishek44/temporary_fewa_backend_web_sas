<?php

namespace Tests\Feature\Migrations;

use App\Models\Medicine;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * Restartability + losslessness of
 * `2026_07_14_150400_migrate_medicine_forms_and_pack_sizes_to_units`.
 *
 * MySQL DDL is not transactional and Laravel does not wrap MySQL migrations in a
 * transaction, so the stretch from the first `medicine_prices` write to the
 * `dropColumn(['form_id','pack_size_id'])` is a non-idempotent window. If the
 * process dies in it (e.g. the deploy box OOM-kills MySQL — the build runs ON the
 * prod box), `form_id` still exists, `migrate` re-enters `up()` from the top, and
 * a plain insert would throw 1062 on `medicine_prices_medicine_tier_unique`
 * forever — bricking the tenant and every migration behind it.
 *
 * This test proves the migration is RESTARTABLE: after re-creating the exact
 * pre-drop state (units + all price rows + all audit rows committed, but the
 * legacy tables/columns still present — the worst-case maximal collision), a
 * second `up()` completes clean and lands an IDENTICAL final state — no 1062, no
 * duplicate rows. It also proves the single clean run is lossless.
 *
 * RefreshTwoDatabases has already migrated everything (so the v2 tables exist and
 * the legacy tables/columns are gone); each phase re-creates the legacy shape and
 * runs the migration's up() against it. MySQL DDL auto-commits, so this test is
 * intentionally the only method in its class and expects a throwaway test DB.
 */
class MedicineFormsPackSizesToUnitsRestartTest extends TestCase
{
    use RefreshDatabase;

    private string $migrationPath = 'database/migrations/tenant/2026_07_14_150400_migrate_medicine_forms_and_pack_sizes_to_units.php';

    public function test_up_is_lossless_on_a_clean_run_and_restartable_after_a_midwindow_crash(): void
    {
        // ── Build a realistic pre-v2 dataset ────────────────────────────────
        $this->recreateLegacyTablesAndColumns();
        [$formIds, $packIds, $medicineIds] = $this->seedPreV2Fixture();

        $migration = require base_path($this->migrationPath);

        // ── PHASE A: one clean run, assert losslessness ─────────────────────
        $migration->up();

        $this->assertFalse(Schema::hasTable('medicine_forms'), 'legacy medicine_forms should be dropped');
        $this->assertFalse(Schema::hasTable('pack_sizes'), 'legacy pack_sizes should be dropped');
        $this->assertFalse(Schema::hasColumn('medicines', 'form_id'), 'medicines.form_id should be dropped');
        $this->assertFalse(Schema::hasColumn('medicines', 'pack_size_id'), 'medicines.pack_size_id should be dropped');

        // Every form -> a unit (1:1); every pack unit-token -> a unit; the "Pack"
        // fallback for a medicine whose only carrier is a bare-number pack.
        $expectedUnitSlugs = ['tablet', 'syrup', 'injection', 'strip', 'ml', 'blister', 'pack'];
        sort($expectedUnitSlugs);
        $this->assertSame($expectedUnitSlugs, $this->unitSlugs());

        // Every medicine holding a form and/or a pack got ONE mrp price row; the
        // form=null pack=null medicine carries nothing, so it gets no row.
        $expectedPrices = [
            // medicine index => [unit slug, qty]  (form wins the unit over the pack token)
            0 => ['tablet', 10],     // form Tablet + pack "Strip of 10"
            1 => ['syrup', 5],       // form Syrup  + pack "5ml"
            2 => ['pack', 100],      // no form, pack "100" (bare number) -> "Pack" fallback
            3 => ['injection', null], // form Injection, no pack -> qty null
        ];
        $snapshotA = $this->priceRows();
        $this->assertSame($this->expectedPriceRows($medicineIds, $expectedPrices), $snapshotA);

        // Legacy rows carry no price — NULL, never 0.00.
        $this->assertSame(0, DB::table('medicine_prices')->whereNotNull('price_npr')->count());

        // The purely-numeric pack "7" that NO medicine referenced is archived, not dropped.
        $this->assertSame(1, $this->orphanArchiveCount());
        $orphan = DB::table('medicine_catalog_audit_logs')
            ->where('subject_type', 'pack_size')->where('action', 'legacy_lookup_migrated')->first();
        $this->assertNotNull($orphan);
        $this->assertSame('7', json_decode($orphan->meta)->label);

        // Exactly one durable summary row.
        $this->assertSame(1, $this->summaryCount());

        $unitsSnapshotA = $this->unitSlugs();
        $auditCountA = DB::table('medicine_catalog_audit_logs')->count(); // 1 orphan + 1 summary

        // ── PHASE B: reconstruct the pre-drop crash state and re-run up() ────
        // Worst case: units + ALL price rows + ALL audit rows are already
        // committed (a plain insert would 1062 on every price and duplicate every
        // audit row); only the legacy tables/columns were never dropped.
        $this->recreateLegacyTablesAndColumns();
        $this->reseedLegacyRowsIdentically($formIds, $packIds, $medicineIds);

        // A second run must NOT throw (no 1062) ...
        $migration->up();

        // ... and must land an IDENTICAL final state — no duplicates anywhere.
        $this->assertFalse(Schema::hasTable('medicine_forms'));
        $this->assertFalse(Schema::hasTable('pack_sizes'));
        $this->assertFalse(Schema::hasColumn('medicines', 'form_id'));
        $this->assertFalse(Schema::hasColumn('medicines', 'pack_size_id'));

        $this->assertSame($unitsSnapshotA, $this->unitSlugs(), 'units must not gain duplicates on re-run');
        $this->assertSame($snapshotA, $this->priceRows(), 'price rows must be identical after re-run');
        $this->assertSame(4, DB::table('medicine_prices')->count(), 'no duplicate price rows');
        $this->assertSame(1, $this->orphanArchiveCount(), 'no duplicate orphan archive row');
        $this->assertSame(1, $this->summaryCount(), 'no duplicate summary row');
        $this->assertSame($auditCountA, DB::table('medicine_catalog_audit_logs')->count(), 'no duplicate audit rows on re-run');
    }

    // ────────────────────────────────────────────────────────────────────────
    // Fixture builders
    // ────────────────────────────────────────────────────────────────────────

    /** Recreate the legacy tables and the two `medicines` columns in their pre-v2 shape. */
    private function recreateLegacyTablesAndColumns(): void
    {
        Schema::dropIfExists('pack_sizes');
        Schema::dropIfExists('medicine_forms');

        Schema::create('medicine_forms', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 100);
            $table->string('slug', 100)->unique();
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('pack_sizes', function (Blueprint $table): void {
            $table->id();
            $table->string('label', 100);
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });

        // The migration's up() drops these FKs + index, so the pre-v2 state must carry them.
        if (! Schema::hasColumn('medicines', 'form_id')) {
            Schema::table('medicines', function (Blueprint $table): void {
                $table->unsignedBigInteger('form_id')->nullable();
                $table->unsignedBigInteger('pack_size_id')->nullable();
                $table->foreign('form_id')->references('id')->on('medicine_forms')->restrictOnDelete();
                $table->foreign('pack_size_id')->references('id')->on('pack_sizes')->restrictOnDelete();
                $table->index(['form_id', 'is_active']);
            });
        }
    }

    /**
     * Seed forms, packs and medicines. Returns [formIds, packIds, medicineIds]
     * so PHASE B can rebuild the identical legacy rows.
     *
     * @return array{0: array<string,int>, 1: array<string,int>, 2: list<int>}
     */
    private function seedPreV2Fixture(): array
    {
        DB::table('medicine_prices')->delete();
        DB::table('units')->delete();
        DB::table('medicine_catalog_audit_logs')->delete();
        DB::table('medicines')->delete();

        $formIds = [
            'tablet' => DB::table('medicine_forms')->insertGetId(['name' => 'Tablet', 'slug' => 'tablet', 'sort_order' => 1, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]),
            'syrup' => DB::table('medicine_forms')->insertGetId(['name' => 'Syrup', 'slug' => 'syrup', 'sort_order' => 2, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]),
            'injection' => DB::table('medicine_forms')->insertGetId(['name' => 'Injection', 'slug' => 'injection', 'sort_order' => 3, 'is_active' => false, 'created_at' => now(), 'updated_at' => now()]),
        ];

        $packIds = [
            'strip' => DB::table('pack_sizes')->insertGetId(['label' => 'Strip of 10', 'sort_order' => 1, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]),
            'ml' => DB::table('pack_sizes')->insertGetId(['label' => '5ml', 'sort_order' => 2, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]),
            'hundred' => DB::table('pack_sizes')->insertGetId(['label' => '100', 'sort_order' => 3, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]),
            'seven' => DB::table('pack_sizes')->insertGetId(['label' => '7', 'sort_order' => 4, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]),
            'blister' => DB::table('pack_sizes')->insertGetId(['label' => 'Blister 15', 'sort_order' => 5, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]),
        ];

        // Five medicines exercising every carrier combination.
        $medicineIds = [
            Medicine::factory()->create()->id, // 0: form Tablet    + pack "Strip of 10"
            Medicine::factory()->create()->id, // 1: form Syrup     + pack "5ml"
            Medicine::factory()->create()->id, // 2: form null      + pack "100"
            Medicine::factory()->create()->id, // 3: form Injection + pack null
            Medicine::factory()->create()->id, // 4: form null      + pack null (carries nothing)
        ];

        $this->assignCarriers($formIds, $packIds, $medicineIds);

        return [$formIds, $packIds, $medicineIds];
    }

    /** Point the seeded medicines at their forms/packs (raw — the columns are not on the model). */
    private function assignCarriers(array $formIds, array $packIds, array $medicineIds): void
    {
        DB::table('medicines')->where('id', $medicineIds[0])->update(['form_id' => $formIds['tablet'], 'pack_size_id' => $packIds['strip']]);
        DB::table('medicines')->where('id', $medicineIds[1])->update(['form_id' => $formIds['syrup'], 'pack_size_id' => $packIds['ml']]);
        DB::table('medicines')->where('id', $medicineIds[2])->update(['form_id' => null, 'pack_size_id' => $packIds['hundred']]);
        DB::table('medicines')->where('id', $medicineIds[3])->update(['form_id' => $formIds['injection'], 'pack_size_id' => null]);
        DB::table('medicines')->where('id', $medicineIds[4])->update(['form_id' => null, 'pack_size_id' => null]);
    }

    /**
     * PHASE B: re-seed the legacy tables with the SAME rows (AUTO_INCREMENT reset
     * to 1 by the drop+create, seeded in the same order, so IDs match PHASE A),
     * and re-point the surviving medicines at them. units / medicine_prices /
     * audit rows are left in place — the committed work of the crashed run.
     */
    private function reseedLegacyRowsIdentically(array $formIds, array $packIds, array $medicineIds): void
    {
        DB::table('medicine_forms')->insert([
            ['id' => $formIds['tablet'], 'name' => 'Tablet', 'slug' => 'tablet', 'sort_order' => 1, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()],
            ['id' => $formIds['syrup'], 'name' => 'Syrup', 'slug' => 'syrup', 'sort_order' => 2, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()],
            ['id' => $formIds['injection'], 'name' => 'Injection', 'slug' => 'injection', 'sort_order' => 3, 'is_active' => false, 'created_at' => now(), 'updated_at' => now()],
        ]);

        DB::table('pack_sizes')->insert([
            ['id' => $packIds['strip'], 'label' => 'Strip of 10', 'sort_order' => 1, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()],
            ['id' => $packIds['ml'], 'label' => '5ml', 'sort_order' => 2, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()],
            ['id' => $packIds['hundred'], 'label' => '100', 'sort_order' => 3, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()],
            ['id' => $packIds['seven'], 'label' => '7', 'sort_order' => 4, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()],
            ['id' => $packIds['blister'], 'label' => 'Blister 15', 'sort_order' => 5, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()],
        ]);

        $this->assignCarriers($formIds, $packIds, $medicineIds);
    }

    // ────────────────────────────────────────────────────────────────────────
    // Snapshot helpers
    // ────────────────────────────────────────────────────────────────────────

    /** @return list<string> sorted, non-deleted unit slugs */
    private function unitSlugs(): array
    {
        $slugs = DB::table('units')->whereNull('deleted_at')->pluck('slug')->all();
        sort($slugs);

        return $slugs;
    }

    /**
     * Business identity of the mrp price rows: [medicine_id, unit slug, qty],
     * ordered by medicine_id. Timestamps and surrogate ids are intentionally
     * excluded — they legitimately differ on a re-run.
     *
     * @return list<array{medicine_id:int, unit:string, qty:?int}>
     */
    private function priceRows(): array
    {
        return DB::table('medicine_prices as p')
            ->join('units as u', 'u.id', '=', 'p.unit_id')
            ->orderBy('p.medicine_id')
            ->get(['p.medicine_id', 'u.slug as unit', 'p.qty'])
            ->map(fn ($r) => ['medicine_id' => (int) $r->medicine_id, 'unit' => $r->unit, 'qty' => $r->qty === null ? null : (int) $r->qty])
            ->all();
    }

    /**
     * @param  list<int>  $medicineIds
     * @param  array<int, array{0:string,1:?int}>  $expected
     * @return list<array{medicine_id:int, unit:string, qty:?int}>
     */
    private function expectedPriceRows(array $medicineIds, array $expected): array
    {
        $rows = [];
        foreach ($expected as $index => [$unit, $qty]) {
            $rows[] = ['medicine_id' => $medicineIds[$index], 'unit' => $unit, 'qty' => $qty];
        }
        usort($rows, fn ($a, $b) => $a['medicine_id'] <=> $b['medicine_id']);

        return $rows;
    }

    private function orphanArchiveCount(): int
    {
        return DB::table('medicine_catalog_audit_logs')
            ->where('subject_type', 'pack_size')
            ->where('action', 'legacy_lookup_migrated')
            ->count();
    }

    private function summaryCount(): int
    {
        return DB::table('medicine_catalog_audit_logs')
            ->where('subject_type', 'migration')
            ->where('action', 'legacy_lookup_migrated')
            ->count();
    }
}
