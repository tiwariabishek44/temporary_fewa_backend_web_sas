<?php

namespace Tests\Feature\Medicines\Market;

use App\Models\Company;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;

/**
 * §6.3 — `medicine_claims.own_price_tier_id` → `price_tiers.id`.
 *
 * The FK is declared by migration 160600, which runs after Track C's
 * `price_tiers` (150200). In the INTEGRATED tree that always holds, so the normal
 * migration run applies the constraint — no branch-order luck. (On the Market
 * track alone `price_tiers` did not exist; that isolation scenario is gone once
 * the tracks are merged, so this test verifies the merged reality directly: the
 * constraint is present, points at `price_tiers`, and is ENFORCED as SET NULL.)
 */
class MedicineClaimPriceTierForeignKeyTest extends MarketTestCase
{
    #[Test]
    public function own_price_tier_id_has_an_enforced_set_null_foreign_key(): void
    {
        $this->assertTrue($this->foreignKeyExists(), 'own_price_tier_id must carry a FK after migration');

        $fk = DB::table('information_schema.KEY_COLUMN_USAGE')
            ->where('TABLE_SCHEMA', DB::connection()->getDatabaseName())
            ->where('TABLE_NAME', 'medicine_claims')
            ->where('COLUMN_NAME', 'own_price_tier_id')
            ->whereNotNull('REFERENCED_TABLE_NAME')
            ->first();

        $this->assertSame('price_tiers', $fk->REFERENCED_TABLE_NAME);
        $this->assertSame('id', $fk->REFERENCED_COLUMN_NAME);

        $rule = DB::table('information_schema.REFERENTIAL_CONSTRAINTS')
            ->where('CONSTRAINT_SCHEMA', DB::connection()->getDatabaseName())
            ->where('TABLE_NAME', 'medicine_claims')
            ->where('CONSTRAINT_NAME', $fk->CONSTRAINT_NAME)
            ->value('DELETE_RULE');
        $this->assertSame('SET NULL', $rule);

        // Enforced, not merely declared. Use an existing tier if the suite seeded
        // one, else create the `mrp` tier (the enum key is unique).
        $tierId = DB::table('price_tiers')->value('id')
            ?? DB::table('price_tiers')->insertGetId([
                'key' => 'mrp',
                'label' => 'MRP',
                'sort_order' => 5,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

        $companyId = (int) Company::factory()->create()->id;
        $medicineId = DB::table('medicines')->insertGetId([
            'name' => 'Lukast 4mg',
            'slug' => 'lukast-4mg-fk-test',
            'company_id' => $companyId,
            'is_active' => true,
            'sort_order' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $claimId = DB::table('medicine_claims')->insertGetId([
            'medicine_id' => $medicineId,
            'business_listing_id' => 1,
            'business_source' => 'ncda_business_listings',
            'is_available' => true,
            'own_price_tier_id' => $tierId,
            'status' => 'approved',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // A tier that does not exist is rejected by the DB.
        try {
            DB::table('medicine_claims')->where('id', $claimId)->update(['own_price_tier_id' => 987654]);
            $this->fail('a non-existent price tier must be rejected by the foreign key');
        } catch (QueryException) {
            // expected.
        }

        // Deleting the tier NULLs the claim rather than orphaning it.
        DB::table('medicine_claims')->where('id', $claimId)->update(['own_price_tier_id' => $tierId]);
        DB::table('price_tiers')->where('id', $tierId)->delete();

        $this->assertNull(
            DB::table('medicine_claims')->where('id', $claimId)->value('own_price_tier_id'),
            'the FK must be nullOnDelete — a deleted tier must not strand a dangling id',
        );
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
}
