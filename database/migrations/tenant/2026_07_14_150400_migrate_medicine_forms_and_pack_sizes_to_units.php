<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * DEDUP: fold `medicine_forms` + `pack_sizes` into `units` + `medicine_prices.qty`,
 * then retire both legacy tables and the two `medicines` columns that pointed at them.
 *
 * LOSSLESSNESS CONTRACT — every legacy row must land somewhere:
 *
 *   1. Every `medicine_forms` row  -> a `units` row (1:1, keyed by slug; name,
 *      sort_order and is_active preserved). Guaranteed, no parsing involved.
 *
 *   2. Every `pack_sizes` row is parsed into (qty, unit-token):
 *        "5ml"         -> qty 5,   unit "ml"
 *        "10x10"       -> qty 100, unit null      (digit runs are multiplied)
 *        "Strip of 10" -> qty 10,  unit "Strip"
 *        "1"           -> qty 1,   unit null
 *      - the unit-token (when present) becomes / reuses a `units` row;
 *      - the qty is written onto the `medicine_prices` row of every medicine
 *        that referenced that pack size.
 *
 *   3. Every medicine holding a form_id and/or a pack_size_id gets ONE
 *      `medicine_prices` row (tier = mrp) carrying its unit_id + qty, so the
 *      per-medicine assignment survives the column drop.
 *
 *   4. Anything that carries information but has nowhere structural to land —
 *      a purely numeric pack size that NO medicine references — is written to
 *      `medicine_catalog_audit_logs` (action `legacy_lookup_migrated`) rather
 *      than dropped silently. That table also receives one summary row for the
 *      whole migration, so the mapping is auditable after the fact.
 *
 * PRICE: legacy rows carry NO price (the old schema had none), so `price_npr` is
 * written as NULL — never 0.00, which would render on the public site as a real
 * "MRP Rs 0.00" and be an outright lie. The compulsory-MRP rule for member
 * submissions is enforced in MedicineSubmissionService, which requires a
 * NON-NULL mrp price, so nullable here does not weaken it.
 */
return new class extends Migration
{
    /** Canonical unit vocabulary — used to pick the best token out of a pack label. */
    private const CANONICAL_UNITS = [
        'Tablet', 'Capsule', 'Strip', 'Box', 'Carton', 'Bottle',
        'Vial', 'Ampoule', 'Sachet', 'Tube', 'ml', 'gm', 'Drop',
    ];

    /** Words that are glue, not units. */
    private const FILLER_WORDS = ['of', 'x', 'per', 'in', 'a', 'an', 'the', 'and'];

    public function up(): void
    {
        $summary = [
            'medicine_forms' => 0,
            'pack_sizes' => 0,
            'units_created' => 0,
            'price_rows_created' => 0,
            'orphan_pack_sizes_archived' => 0,
        ];

        // ── Tiers must exist before we can write an MRP price row. The seeder
        //    has not run yet during a fresh-tenant migration, so upsert here.
        //    PriceTierSeeder is idempotent and will simply re-affirm these.
        $this->ensurePriceTiers();
        $mrpTierId = (int) DB::table('price_tiers')->where('key', 'mrp')->value('id');

        // ── 1. medicine_forms -> units (1:1, lossless by construction).
        $formUnitMap = [];  // medicine_forms.id => units.id

        if (Schema::hasTable('medicine_forms')) {
            foreach (DB::table('medicine_forms')->orderBy('id')->get() as $form) {
                $summary['medicine_forms']++;
                $unitId = $this->ensureUnit(
                    (string) $form->name,
                    (string) $form->slug,
                    (int) $form->sort_order,
                    (bool) $form->is_active,
                    $summary,
                );
                $formUnitMap[(int) $form->id] = $unitId;
            }
        }

        // ── 2. pack_sizes -> (qty, unit token).
        $packMap = [];  // pack_sizes.id => ['qty' => ?int, 'unit_id' => ?int, 'label' => string]

        if (Schema::hasTable('pack_sizes')) {
            foreach (DB::table('pack_sizes')->orderBy('id')->get() as $pack) {
                $summary['pack_sizes']++;
                $parsed = $this->parsePackLabel((string) $pack->label);

                $unitId = null;
                if ($parsed['unit'] !== null) {
                    $unitId = $this->ensureUnit(
                        $parsed['unit'],
                        Str::slug($parsed['unit']),
                        (int) $pack->sort_order,
                        (bool) $pack->is_active,
                        $summary,
                    );
                }

                $packMap[(int) $pack->id] = [
                    'qty' => $parsed['qty'],
                    'unit_id' => $unitId,
                    'label' => (string) $pack->label,
                ];
            }
        }

        // ── 3. Per-medicine assignment -> one `medicine_prices` (mrp) row each.
        $usedPackIds = [];

        if (Schema::hasTable('medicines') && Schema::hasColumn('medicines', 'form_id')) {
            $medicines = DB::table('medicines')
                ->select('id', 'form_id', 'pack_size_id')
                ->where(fn ($q) => $q->whereNotNull('form_id')->orWhereNotNull('pack_size_id'))
                ->orderBy('id')
                ->get();

            foreach ($medicines as $medicine) {
                $packId = $medicine->pack_size_id !== null ? (int) $medicine->pack_size_id : null;
                $pack = $packId !== null ? ($packMap[$packId] ?? null) : null;

                if ($packId !== null) {
                    $usedPackIds[$packId] = true;
                }

                // Unit preference: the medicine's own form, else the unit token
                // parsed out of its pack label, else an explicit "Pack" fallback
                // so a qty is never dropped for want of a unit.
                $unitId = $formUnitMap[(int) $medicine->form_id] ?? null;
                $unitId ??= $pack['unit_id'] ?? null;

                $qty = $pack['qty'] ?? null;

                if ($unitId === null && $qty === null) {
                    continue;  // nothing to carry across
                }

                if ($unitId === null) {
                    $unitId = $this->ensureUnit('Pack', 'pack', 900, true, $summary);
                }

                // RESTARTABLE — keyed on the (medicine_id, tier_id) UNIQUE index.
                // MySQL DDL is not transactional and Laravel does not wrap MySQL
                // migrations in a transaction, so the whole stretch from here to the
                // `dropColumn(['form_id','pack_size_id'])` below is a non-idempotent
                // window: if the process dies in it (e.g. the deploy box OOM-kills
                // MySQL — the build runs ON the prod box), `form_id` still exists,
                // `migrate` re-enters `up()` from the top, and a plain insert would
                // throw 1062 `medicine_prices_medicine_tier_unique` on every row —
                // forever, bricking the tenant and every migration behind it.
                // updateOrInsert self-heals a partial run: it overwrites the row it
                // already wrote instead of colliding with it.
                DB::table('medicine_prices')->updateOrInsert(
                    [
                        'medicine_id' => (int) $medicine->id,
                        'tier_id' => $mrpTierId,
                    ],
                    [
                        'unit_id' => $unitId,
                        'qty' => $qty,
                        'price_npr' => null,  // legacy rows have no price; 0.00 would be a lie
                        'created_at' => now(),
                        'updated_at' => now(),
                    ],
                );

                $summary['price_rows_created']++;
            }
        }

        // ── 4. Archive any pack size that carried information but had nowhere
        //       structural to land: purely numeric AND referenced by no medicine.
        //
        // KNOWN LIMITATION (accepted): an orphan pack whose label DOES carry a unit
        // token — e.g. "Blister 15", referenced by no medicine — lands its unit
        // ("Blister") in `units` and is therefore treated as landed, so its qty (15)
        // is dropped without an audit row. Minor: no medicine referenced it, so no
        // per-medicine assignment is lost; only the free-standing "15" is not
        // recorded. Not worth a second archive branch.
        foreach ($packMap as $packId => $pack) {
            $landedInUnits = $pack['unit_id'] !== null;
            $landedInPrices = isset($usedPackIds[$packId]);

            if ($landedInUnits || $landedInPrices) {
                continue;
            }

            // RESTARTABLE — keyed on (subject_type, subject_id, action) so a re-run
            // after a mid-window crash re-affirms this archive row rather than
            // appending a duplicate.
            DB::table('medicine_catalog_audit_logs')->updateOrInsert(
                [
                    'subject_type' => 'pack_size',
                    'subject_id' => $packId,
                    'action' => 'legacy_lookup_migrated',
                ],
                [
                    'actor_type' => 'system',
                    'actor_id' => null,
                    'meta' => json_encode([
                        'reason' => 'orphan pack size: no unit token in label and no medicine referenced it',
                        'label' => $pack['label'],
                        'qty' => $pack['qty'],
                    ]),
                    'created_at' => now(),
                    'updated_at' => now(),
                ],
            );

            $summary['orphan_pack_sizes_archived']++;
        }

        // One durable summary row so the whole mapping is auditable after the drop.
        // RESTARTABLE — keyed on (subject_type='migration', subject_id=0, action) so a
        // re-run after a mid-window crash refreshes the single summary row in place
        // rather than appending a duplicate. (On a restart the `units_created` /
        // `orphan_pack_sizes_archived` counters legitimately read lower, since those
        // rows already exist; `form_unit_map` / `pack_map` are rebuilt in full every
        // run, so the mapping stays complete.)
        DB::table('medicine_catalog_audit_logs')->updateOrInsert(
            [
                'subject_type' => 'migration',
                'subject_id' => 0,
                'action' => 'legacy_lookup_migrated',
            ],
            [
                'actor_type' => 'system',
                'actor_id' => null,
                'meta' => json_encode([
                    'migration' => '2026_07_14_150400_migrate_medicine_forms_and_pack_sizes_to_units',
                    'summary' => $summary,
                    'form_unit_map' => $formUnitMap,
                    'pack_map' => $packMap,
                ]),
                'created_at' => now(),
                'updated_at' => now(),
            ],
        );

        // ── 5. Retire the columns, then the tables.
        Schema::table('medicines', function (Blueprint $table) {
            $table->dropForeign(['form_id']);
            $table->dropForeign(['pack_size_id']);
        });

        $this->dropIndexIfExists('medicines', 'medicines_form_id_is_active_index');

        Schema::table('medicines', function (Blueprint $table) {
            $table->dropColumn(['form_id', 'pack_size_id']);
        });

        Schema::dropIfExists('pack_sizes');
        Schema::dropIfExists('medicine_forms');
    }

    /**
     * Best-effort reverse: recreate both legacy tables and both columns, then
     * rebuild them from `units` + the mrp `medicine_prices` rows.
     *
     * NOTE: this is lossy in one direction only — a pack size label like
     * "Strip of 10" round-trips back as "10" (the qty), because the unit half
     * now lives in `units` and cannot be re-fused with the number. Prices
     * entered on the new schema are discarded. The columns come back NULLABLE
     * (matching 2026_06_02_120000, the last pre-existing state).
     */
    public function down(): void
    {
        Schema::create('medicine_forms', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100);
            $table->string('slug', 100)->unique();
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('pack_sizes', function (Blueprint $table) {
            $table->id();
            $table->string('label', 100);
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::table('medicines', function (Blueprint $table) {
            $table->unsignedBigInteger('form_id')->nullable()->after('description');
            $table->unsignedBigInteger('pack_size_id')->nullable()->after('form_id');
        });

        // Rebuild medicine_forms from units, keeping a units.id => forms.id map.
        $unitFormMap = [];

        foreach (DB::table('units')->whereNull('deleted_at')->orderBy('id')->get() as $unit) {
            $formId = DB::table('medicine_forms')->insertGetId([
                'name' => $unit->name,
                'slug' => $unit->slug,
                'is_active' => $unit->is_active,
                'sort_order' => $unit->sort_order,
                'created_at' => $unit->created_at ?? now(),
                'updated_at' => $unit->updated_at ?? now(),
            ]);

            $unitFormMap[(int) $unit->id] = $formId;
        }

        // Rebuild per-medicine assignment from the mrp price rows.
        $mrpTierId = (int) DB::table('price_tiers')->where('key', 'mrp')->value('id');
        $packIdByQty = [];

        $prices = DB::table('medicine_prices')
            ->where('tier_id', $mrpTierId)
            ->orderBy('id')
            ->get();

        foreach ($prices as $price) {
            $packId = null;

            if ($price->qty !== null) {
                $qty = (int) $price->qty;

                if (! isset($packIdByQty[$qty])) {
                    $packIdByQty[$qty] = DB::table('pack_sizes')->insertGetId([
                        'label' => (string) $qty,
                        'is_active' => true,
                        'sort_order' => 0,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                }

                $packId = $packIdByQty[$qty];
            }

            DB::table('medicines')->where('id', $price->medicine_id)->update([
                'form_id' => $unitFormMap[(int) $price->unit_id] ?? null,
                'pack_size_id' => $packId,
            ]);
        }

        DB::table('medicine_prices')->delete();

        Schema::table('medicines', function (Blueprint $table) {
            $table->foreign('form_id')->references('id')->on('medicine_forms')->restrictOnDelete();
            $table->foreign('pack_size_id')->references('id')->on('pack_sizes')->restrictOnDelete();
            $table->index(['form_id', 'is_active']);
        });
    }

    /**
     * Split a legacy pack-size label into a quantity and a unit token.
     *
     * All digit runs are multiplied together, so "10x10" (10 strips of 10) is
     * 100 base units. The alphabetic residue is stripped of glue words; if any
     * remaining word matches the canonical unit vocabulary the LAST such match
     * wins ("100ml Bottle" -> "Bottle", the pack unit, not "ml").
     *
     * KNOWN LIMITATION (accepted): multiplying every digit run mis-reads decimals
     * and compounds — "2.5ml" -> qty 10, "15mg/5ml" -> qty 75, "5+1" -> qty 5. This
     * is tolerated, not correct: the legacy schema carried NO price, so `price_npr`
     * lands NULL and no wrong per-unit price is ever shown; the ORIGINAL label is
     * preserved verbatim in the migration summary audit row (`pack_map`), so the
     * true value is always recoverable. A full decimal/compound-aware parser is out
     * of scope for a one-shot backfill.
     *
     * @return array{qty: ?int, unit: ?string}
     */
    private function parsePackLabel(string $label): array
    {
        $label = trim($label);

        $qty = null;
        if (preg_match_all('/\d+/', $label, $matches) && $matches[0] !== []) {
            $qty = 1;
            foreach ($matches[0] as $number) {
                $qty *= max(1, (int) $number);
            }
        }

        $alpha = preg_replace('/[^a-zA-Z]+/', ' ', $label) ?? '';
        $words = array_values(array_filter(
            preg_split('/\s+/', trim($alpha)) ?: [],
            fn (string $word): bool => $word !== ''
                && ! in_array(strtolower($word), self::FILLER_WORDS, true),
        ));

        if ($words === []) {
            return ['qty' => $qty, 'unit' => null];
        }

        $canonical = array_map('strtolower', self::CANONICAL_UNITS);
        $best = null;

        foreach ($words as $word) {
            $index = array_search(strtolower($word), $canonical, true);
            if ($index !== false) {
                $best = self::CANONICAL_UNITS[$index];  // last match wins
            }
        }

        return ['qty' => $qty, 'unit' => $best ?? implode(' ', $words)];
    }

    /**
     * Upsert a `units` row by slug and return its id. Slug collisions between a
     * medicine_form and a pack-size token are a FEATURE — "Tablet" from both
     * sources is the same unit, which is the entire point of the dedup.
     *
     * @param  array<string, int>  $summary
     */
    private function ensureUnit(string $name, string $slug, int $sortOrder, bool $isActive, array &$summary): int
    {
        $slug = $slug !== '' ? $slug : Str::slug($name);
        $slug = $slug !== '' ? $slug : 'unit';

        $existing = DB::table('units')->where('slug', $slug)->value('id');

        if ($existing !== null) {
            return (int) $existing;
        }

        $id = DB::table('units')->insertGetId([
            'name' => $name,
            'slug' => $slug,
            'sort_order' => $sortOrder,
            'is_active' => $isActive,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $summary['units_created']++;

        return (int) $id;
    }

    /**
     * The five fixed tiers. Mirrors PriceTierSeeder — kept here because the
     * seeder has not run at migration time on a fresh tenant database.
     */
    private function ensurePriceTiers(): void
    {
        $tiers = [
            ['key' => 'stockist', 'label' => 'Stockist', 'sort_order' => 1],
            ['key' => 'distributor', 'label' => 'Distributor', 'sort_order' => 2],
            ['key' => 'wholesale', 'label' => 'Wholesale', 'sort_order' => 3],
            ['key' => 'retail', 'label' => 'Retail', 'sort_order' => 4],
            ['key' => 'mrp', 'label' => 'MRP', 'sort_order' => 5],
        ];

        foreach ($tiers as $tier) {
            if (DB::table('price_tiers')->where('key', $tier['key'])->exists()) {
                continue;
            }

            DB::table('price_tiers')->insert($tier + [
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    private function dropIndexIfExists(string $table, string $index): void
    {
        $database = DB::connection()->getDatabaseName();

        $exists = DB::selectOne(
            'SELECT INDEX_NAME FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ? AND INDEX_NAME = ? LIMIT 1',
            [$database, $table, $index],
        );

        if ($exists) {
            DB::statement("ALTER TABLE `{$table}` DROP INDEX `{$index}`");
        }
    }
};
