<?php

use Database\Seeders\UnitSeeder;
use Illuminate\Database\Migrations\Migration;

/**
 * Backfill the canonical `units` vocabulary onto tenants that were provisioned
 * before it existed.
 *
 * ## Why this is a migration and not a deploy-checklist line
 * INSTALL-ONLY SEEDER TRAP, 4th occurrence — and this one is worse than the
 * label suggests. `UnitSeeder` is referenced from exactly one place in the whole
 * codebase: `DatabaseSeeder`. `DatabaseSeeder` is reachable only through
 * `tenants:seed` (config/tenancy.php `seeder_parameters`), and NOTHING calls it:
 *
 *   - provisioning does NOT — `ProvisionTenantJob::stepSeedAppData()` seeds from
 *     a `SeedTemplate`, whose default list is four seeders
 *     (RolesAndPermissions, AppSettings, ThemeSettings, NepalAdministrativeDivisions)
 *     and deliberately omits dictionary content;
 *   - `deploy/deploy.sh` does NOT — it re-seeds only `MedicinePermissionsSeeder`.
 *
 * So `UnitSeeder` has effectively never run for ANY tenant, old or new. This
 * migration is the first thing that actually plants the vocabulary.
 *
 * Production confirms it: `tenantncda` holds 1,853 generics, 260 companies and
 * 16 definitions — the DIMS import plainly ran — alongside **0 units**. The
 * owner's report was "unable to add units ... no add option": with no rows and
 * (until the sibling commit) no panel, the vocabulary simply did not exist.
 *
 * ## THIS MIGRATION ALONE WOULD EXPIRE — hence the paired provisioning step
 * A freshly provisioned tenant imports `database/schema/tenant-schema.sql`,
 * which ships the `migrations` table PRE-POPULATED and carries no data rows
 * (`grep -c 'INSERT INTO \`units\`'` on it → 0). `ProvisionTenantJob::stepMigrate()`
 * then skips `tenants:migrate` entirely when drift is 0. TODAY the dump's cutoff
 * is 2026_07_17_120000, so this migration is drift and DOES run for new tenants —
 * but the next `php artisan tenants:dump-schema` would end that silently and
 * return new tenants to 0 units, i.e. the original bug with a green suite.
 *
 * The established defense for exactly this is a complementary provisioning step —
 * see `ProvisionTenantJob`'s D4 ID-card step, which exists for the same reason
 * ("the migration may be skipped, so this step guarantees the default exists").
 * Units now have one: `ProvisionTenantJob::stepSeedUnits()`, logged as the
 * `seed_units` provisioning step. It runs UnitSeeder for every new tenant
 * unconditionally and never consults the dump's cutoff, so regenerating the dump
 * cannot disarm it. This migration therefore covers only the EXISTING fleet; new
 * tenants are covered by the step whether or not this migration runs, and because
 * UnitSeeder upserts by slug, a tenant on which BOTH fire ends up with one set of
 * 13 rows, not two.
 *
 * The step deliberately lives in the job rather than in
 * `SeedTemplate::defaultSeederList()`: that list is only a fallback that
 * `SeedTemplate::seeders()` skips outright once a template names its own seeders,
 * so it could not guarantee anything. See stepSeedUnits()'s docblock.
 *
 * The three prior occurrences of this exact trap:
 *   - `DistrictCodeSeeder`      — never wired into provisioning ⇒ NULL district
 *                                 codes on 27/28 tenants, blank choropleths.
 *   - `ModuleSectorSeeder`      — skipped by deploy.sh ⇒ module/sector pivots dark.
 *   - `MedicineDefinitionSeeder`— same DatabaseSeeder-only wiring as this one.
 * The v2 design doc predicted this one specifically
 * (docs/specs/2026-07-14-medicine-catalog-v2-design.md §"install-only seeders").
 * A checklist line is not a defense against a repeat; running it automatically
 * is. `deploy/deploy.sh:143` runs `php artisan tenants:migrate --force` on every
 * deploy (and fails the deploy if any tenant is left pending), so this reaches
 * every existing tenant with no human step. NB it is the deploy script, not a
 * container entrypoint — nothing in the image invokes `tenants:migrate`, so a
 * container restart alone does not apply it.
 *
 * ## Why it is safe to run on every tenant
 * `units` is created fleet-wide by 2026_07_14_150100, and `DatabaseSeeder` treats
 * it as tenant-wide lookup data seeded regardless of module. Thirteen inert rows
 * in a lookup table are not "turning medicines on" anywhere: nothing reads
 * `units` outside the medicines module, and 2026_07_14_150400 already writes to
 * this same table on every tenant when it folds in legacy `medicine_forms`.
 *
 * Deliberately NOT gated on `Settings::isModuleEnabled('medicines')`: gating
 * would re-open the same trap from the other side, since a tenant that installs
 * medicines LATER has no listener that seeds units (unlike trade roles, which
 * have SeedTradeRoleCategoriesOnMedicinesInstall).
 *
 * `UnitSeeder` is idempotent — `Unit::withTrashed()->updateOrCreate(['slug' =>
 * …])`, an upsert and never a blind insert — so re-running it creates no
 * duplicates, and `withTrashed()` means a unit an admin soft-deleted is matched
 * rather than resurrected as a second row with the same slug (the `slug` unique
 * index would otherwise raise 1062).
 *
 * WHAT IT DOES AND DOES NOT PRESERVE — be precise, this is the only destructive
 * edge. The seeder writes exactly its own 13 slugs and never touches any other
 * row, so units an admin ADDED are genuinely untouched. But for one of the 13
 * canonical slugs the update half of the upsert OVERWRITES the row: an admin who
 * renamed `tablet` to "Tab." gets "Tablet" back, a custom `sort_order` is reset
 * to the seeder's index, and `is_active` is forced back to true. The row `id` is
 * kept, so `medicine_prices.unit_id` and every other FK survive; a soft-deleted
 * row also stays soft-deleted, because `deleted_at` is not in the update payload
 * — but it comes back with `is_active = true` underneath the tombstone.
 * SeedUnitsForExistingTenantsTest pins all of this
 * (test_it_reverts_admin_edits_to_a_canonical_unit).
 *
 * That is accepted, not accidental: reverting a label is recoverable in one
 * click from Brands -> Units & Tiers, whereas the alternative — matching on
 * `name` — would duplicate the slug and raise 1062.
 *
 * ## Why the tenancy guard
 * Same guard, for the same reason, as 2026_07_14_160500_seed_trade_role_categories
 * and 2026_07_12_000001_seed_default_id_card_template: `tenants:migrate` wraps
 * every tenant in `tenancy()->initialized`, but the test suite's `migrate:fresh`
 * on the raw tenant connection does not. Without it this would plant 13 rows in
 * every test database and silently rewrite the baseline other suites assert
 * against (e.g. UnitServiceTest counts units). SeedUnitsForExistingTenantsTest
 * drives both branches explicitly.
 *
 * DATA migration: adds no columns, so it does NOT require regenerating
 * database/schema/tenant-schema.sql.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! tenancy()->initialized) {
            return;
        }

        (new UnitSeeder)->run();
    }

    /**
     * Deliberately NOT reversible.
     *
     * Rolling back would have to delete the units — but `medicine_prices.unit_id`
     * is a restrictOnDelete FK, so any unit an admin has already priced against
     * cannot be removed, and removing the rest would destroy live vocabulary to
     * undo a seed. Units are inert when unused; an admin can deactivate any they
     * do not want from Brands -> Units & Tiers.
     */
    public function down(): void
    {
        // no-op by design — see above.
    }
};
