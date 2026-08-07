<?php

namespace Tests\Feature\Models;

use App\Models\PriceTier;
use Database\Seeders\PriceTierSeeder;
use RuntimeException;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * `price_tiers` is a FIXED list of five. The DB cannot express that on its own:
 * the restrictOnDelete FKs from `medicine_prices` / `medicine_claims` only block
 * deletion of a tier that is CURRENTLY referenced, so an unreferenced tier would
 * be freely deletable — and deleting `mrp` would silently break the
 * compulsory-MRP rule in MedicineSubmissionService. Hence the model guard.
 */
class PriceTierTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        (new PriceTierSeeder)->run();
    }

    public function test_the_seeder_creates_exactly_the_fixed_five(): void
    {
        $this->assertSame(5, PriceTier::query()->count());

        $this->assertSame(
            ['stockist', 'distributor', 'wholesale', 'retail', 'mrp'],
            PriceTier::query()->ordered()->pluck('key')->all(),
        );
    }

    public function test_the_seeder_is_idempotent(): void
    {
        (new PriceTierSeeder)->run();
        (new PriceTierSeeder)->run();

        $this->assertSame(5, PriceTier::query()->count());
    }

    /**
     * The five names deliberately match the existing `price_item_tiers` enum, so
     * the vocabulary is consistent across the codebase. If someone renames one
     * here, this fails and they go and check the other.
     */
    public function test_the_keys_match_the_existing_price_item_tiers_vocabulary(): void
    {
        $this->assertSame(
            ['stockist', 'distributor', 'wholesale', 'retail', 'mrp'],
            PriceTier::FIXED_KEYS,
        );
    }

    public function test_a_fixed_tier_cannot_be_deleted(): void
    {
        $mrp = PriceTier::query()->where('key', PriceTier::KEY_MRP)->firstOrFail();

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage("Price tier 'mrp' is a fixed tier and cannot be deleted.");

        $mrp->delete();
    }

    public function test_every_fixed_tier_is_undeletable_not_just_mrp(): void
    {
        foreach (PriceTier::FIXED_KEYS as $key) {
            $tier = PriceTier::query()->where('key', $key)->firstOrFail();

            try {
                $tier->delete();
                $this->fail("Price tier '{$key}' should not be deletable.");
            } catch (RuntimeException) {
                // expected
            }
        }

        $this->assertSame(5, PriceTier::query()->count());
    }

    /**
     * Renaming `mrp` would break every lookup by key — including the one that
     * enforces the compulsory MRP. The key is frozen.
     */
    public function test_a_fixed_tiers_key_cannot_be_changed(): void
    {
        $mrp = PriceTier::query()->where('key', PriceTier::KEY_MRP)->firstOrFail();

        $this->expectException(RuntimeException::class);

        $mrp->update(['key' => 'maximum_retail_price']);
    }

    /** The label IS editable — only the key is frozen. */
    public function test_a_fixed_tiers_label_can_still_be_changed(): void
    {
        $mrp = PriceTier::query()->where('key', PriceTier::KEY_MRP)->firstOrFail();

        $mrp->update(['label' => 'Maximum Retail Price']);

        $this->assertSame('Maximum Retail Price', $mrp->fresh()->label);
        $this->assertSame('mrp', $mrp->fresh()->key);
    }

    public function test_mrp_id_helper_resolves_the_mrp_tier(): void
    {
        $expected = PriceTier::query()->where('key', 'mrp')->value('id');

        $this->assertSame((int) $expected, PriceTier::mrpId());
    }
}
