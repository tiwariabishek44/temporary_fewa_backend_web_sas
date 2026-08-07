<?php

namespace Database\Seeders;

use App\Models\Unit;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/**
 * The canonical unit vocabulary. Replaces MedicineFormSeeder, which retired
 * with the `medicine_forms` table.
 *
 * Idempotent (upsert by slug). Additive with respect to units an ADMIN added:
 * those carry slugs outside self::UNITS, so this seeder never sees, removes or
 * deactivates them.
 *
 * It is NOT additive with respect to the 13 canonical slugs. updateOrCreate()
 * matches on `slug` and then WRITES `name`, `sort_order` and `is_active`, so a
 * canonical unit an admin renamed or deactivated is reverted: "Tab." becomes
 * "Tablet" again, a hand-set `sort_order` is reset to the seeder's index, and
 * `is_active` is forced back to true. The row `id` is preserved, so
 * `medicine_prices.unit_id` and other FKs are unaffected, and `deleted_at` is
 * left alone so a soft-deleted unit stays soft-deleted (with `is_active` true
 * underneath). Pinned by
 * SeedUnitsForExistingTenantsTest::test_it_reverts_admin_edits_to_a_canonical_unit.
 *
 * That trade-off is deliberate: matching on `name` instead would create a second
 * row for the same slug and raise 1062 on the unique index, while a reverted
 * label is one click to fix in Brands → Units & Tiers.
 *
 * The 2026_07_14_150400 migration folds the old `medicine_forms` rows in by
 * slug, so a tenant that had renamed "Tablet" keeps its ROW (same id, same FK
 * references) rather than gaining a duplicate — the name itself is re-affirmed
 * back to the canonical one.
 */
class UnitSeeder extends Seeder
{
    /** @var list<string> */
    public const UNITS = [
        'Tablet', 'Capsule', 'Strip', 'Box', 'Carton', 'Bottle',
        'Vial', 'Ampoule', 'Sachet', 'Tube', 'ml', 'gm', 'Drop',
    ];

    public function run(): void
    {
        foreach (self::UNITS as $i => $name) {
            Unit::withTrashed()->updateOrCreate(
                ['slug' => Str::slug($name)],
                ['name' => $name, 'sort_order' => $i, 'is_active' => true],
            );
        }
    }
}
