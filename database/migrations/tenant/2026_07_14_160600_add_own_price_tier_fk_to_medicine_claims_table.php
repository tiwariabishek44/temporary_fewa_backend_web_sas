<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Medicine Catalog v2 §6.3 — `medicine_claims.own_price_tier_id` → `price_tiers.id`.
 *
 * ## Why this is its own migration
 * The FK used to sit inside 160300 (create_medicine_claims_table) behind
 * `if (Schema::hasTable('price_tiers'))`. `price_tiers` is created by the
 * Commercial track (150200), which sorts BEFORE 160300, so on the merged tree the
 * guard is always true and the FK lands. But a deploy of the Market track ALONE
 * would run 160300, find no `price_tiers`, skip the FK — and RECORD 160300 as done.
 * Nothing would ever add the FK afterwards. That is the same shape of bug that has
 * already cost this fleet three incidents (DistrictCodeSeeder unwired from
 * provisioning; ModuleSectorSeeder skipped by deploy.sh; the perms-seeder gap):
 * a step that only runs on one path, failing silently on the other.
 *
 * Pulling it into its own migration makes it correct by CONSTRUCTION rather than by
 * merge-order luck:
 *
 *   - It sorts after `price_tiers` (150200 < 160600), so on the merged tree it runs
 *     with the table present and adds the FK — unconditionally, no `if`.
 *   - It is IDEMPOTENT: if the FK is already there (e.g. an environment that ran the
 *     old conditional version of 160300), it is a no-op rather than a duplicate-key
 *     error.
 *   - If `price_tiers` is genuinely missing on a real tenant, it THROWS. A throwing
 *     migration is NOT recorded in the `migrations` table, so the next `migrate`
 *     RETRIES it once Track C lands. The failure is loud and self-healing, and the
 *     FK can never end up permanently absent.
 *
 * The one path that does not throw is the schema build with no tenant context — the
 * test harness's `migrate:fresh` on the tenant connection (same `tenancy()->initialized`
 * guard as 2026_07_14_160500 and 2026_07_12_000001). This branch has no `price_tiers`
 * yet (it is Track C's), so the suite must still be able to build its schema. The
 * moment Track C merges, `price_tiers` exists at 150200 and this migration adds the
 * FK on that path too — the exemption evaporates rather than becoming permanent.
 * MedicineClaimPriceTierForeignKeyTest exercises this migration directly, against a
 * real `price_tiers` table, so the FK is proven rather than assumed.
 */
return new class extends Migration
{
    private const FK = 'medicine_claims_own_price_tier_id_foreign';

    public function up(): void
    {
        if (! Schema::hasTable('medicine_claims') || $this->foreignKeyExists()) {
            return;
        }

        if (! Schema::hasTable('price_tiers')) {
            // No tenant context = the test/CI schema build, which may legitimately
            // predate Track C. Everything else is a real deploy and must fail loudly.
            if (! tenancy()->initialized) {
                return;
            }

            throw new RuntimeException(
                'medicine_claims.own_price_tier_id needs the `price_tiers` table (Medicine Catalog '
                .'v2 Commercial track, 2026_07_14_150200_create_price_tiers_table). It is missing, so '
                .'this migration is NOT recording itself as run: merge/deploy the Commercial track and '
                .'re-run `tenants:migrate` — the FK will be added then. Skipping silently is how the FK '
                .'went missing for good.'
            );
        }

        Schema::table('medicine_claims', function (Blueprint $table): void {
            $table->foreign('own_price_tier_id', self::FK)
                ->references('id')->on('price_tiers')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('medicine_claims') || ! $this->foreignKeyExists()) {
            return;
        }

        Schema::table('medicine_claims', function (Blueprint $table): void {
            $table->dropForeign(self::FK);
        });
    }

    private function foreignKeyExists(): bool
    {
        return DB::table('information_schema.KEY_COLUMN_USAGE')
            ->where('TABLE_SCHEMA', DB::connection()->getDatabaseName())
            ->where('TABLE_NAME', 'medicine_claims')
            ->where('COLUMN_NAME', 'own_price_tier_id')
            ->whereNotNull('REFERENCED_TABLE_NAME')
            ->exists();
    }
};
