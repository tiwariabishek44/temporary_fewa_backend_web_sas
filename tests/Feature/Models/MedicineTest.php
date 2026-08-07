<?php

namespace Tests\Feature\Models;

use App\Models\Company;
use App\Models\Generic;
use App\Models\Medicine;
use App\Models\MedicinePrice;
use App\Models\PriceTier;
use App\Models\Unit;
use Database\Seeders\PriceTierSeeder;
use Illuminate\Database\QueryException;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class MedicineTest extends TestCase
{
    use RefreshDatabase;

    /**
     * The `form` + `packSize` relations retired 2026-07-14. A brand's unit and
     * pack quantity are per-TIER facts (a Box is 100 tablets of one brand and
     * 60 of another), so they live on `medicine_prices` instead.
     */
    public function test_medicine_has_company_generic_and_tier_prices(): void
    {
        (new PriceTierSeeder)->run();

        $company = Company::query()->create(['name' => 'Cipla', 'slug' => 'cipla', 'country' => 'IN']);
        $gen = Generic::query()->create(['name' => 'Paracetamol', 'slug' => 'paracetamol']);
        $tablet = Unit::factory()->named('Tablet')->create();
        $box = Unit::factory()->named('Box')->create();

        $med = Medicine::query()->create([
            'name' => 'Crocin 500',
            'slug' => 'crocin-500',
            'strength' => '500mg',
            'company_id' => $company->id,
            'generic_id' => $gen->id,
            'is_active' => true,
        ]);

        MedicinePrice::factory()->tier(PriceTier::KEY_MRP)->create([
            'medicine_id' => $med->id, 'unit_id' => $tablet->id, 'qty' => 1, 'price_npr' => '7.00',
        ]);
        MedicinePrice::factory()->tier(PriceTier::KEY_WHOLESALE)->create([
            'medicine_id' => $med->id, 'unit_id' => $box->id, 'qty' => 100, 'price_npr' => '650.00',
        ]);

        $loaded = $med->fresh(['company', 'generic', 'prices.tier', 'prices.unit']);

        $this->assertSame('Cipla', $loaded->company->name);
        $this->assertSame('Paracetamol', $loaded->generic->name);
        $this->assertCount(2, $loaded->prices);

        $mrp = $loaded->mrpPrice();
        $this->assertNotNull($mrp);
        $this->assertSame('Tablet', $mrp->unit->name);
        $this->assertSame('7.00', (string) $mrp->price_npr);
    }

    /**
     * Why `qty` exists: it makes tiers comparable. Rs 650 for a Box of 100 is
     * Rs 6.50 per tablet — which is what the UI shows, and what a buyer actually
     * compares against the Rs 7.00 MRP.
     */
    public function test_price_per_base_unit_makes_tiers_comparable(): void
    {
        (new PriceTierSeeder)->run();

        $med = Medicine::factory()->create();
        $box = Unit::factory()->named('Box')->create();
        $tablet = Unit::factory()->named('Tablet')->create();

        $wholesale = MedicinePrice::factory()->tier(PriceTier::KEY_WHOLESALE)->create([
            'medicine_id' => $med->id, 'unit_id' => $box->id, 'qty' => 100, 'price_npr' => '650.00',
        ]);
        $mrp = MedicinePrice::factory()->tier(PriceTier::KEY_MRP)->create([
            'medicine_id' => $med->id, 'unit_id' => $tablet->id, 'qty' => 1, 'price_npr' => '7.00',
        ]);

        $this->assertSame(6.5, $wholesale->pricePerBaseUnit());
        $this->assertSame(7.0, $mrp->pricePerBaseUnit());

        // Accessor form, for views and API resources.
        $this->assertSame(6.5, $wholesale->price_per_base_unit);
    }

    /**
     * NULL rather than a wrong number. A legacy row migrated off `pack_sizes`
     * carries a unit and a qty but NO price, and dividing by a null/zero qty
     * would either fatal or invent a per-unit price equal to the pack price.
     */
    public function test_price_per_base_unit_is_null_when_price_or_qty_is_unknown(): void
    {
        (new PriceTierSeeder)->run();

        $med = Medicine::factory()->create();
        $unit = Unit::factory()->named('Strip')->create();

        $noPrice = MedicinePrice::factory()->tier(PriceTier::KEY_RETAIL)->create([
            'medicine_id' => $med->id, 'unit_id' => $unit->id, 'qty' => 10, 'price_npr' => null,
        ]);
        $noQty = MedicinePrice::factory()->tier(PriceTier::KEY_MRP)->create([
            'medicine_id' => $med->id, 'unit_id' => $unit->id, 'qty' => null, 'price_npr' => '70.00',
        ]);

        $this->assertNull($noPrice->pricePerBaseUnit());
        $this->assertNull($noQty->pricePerBaseUnit());
    }

    /** unique(medicine_id, tier_id) — a brand cannot have two MRPs. */
    public function test_a_brand_cannot_have_two_prices_on_the_same_tier(): void
    {
        (new PriceTierSeeder)->run();

        $med = Medicine::factory()->create();
        $unit = Unit::factory()->named('Tablet')->create();

        MedicinePrice::factory()->tier(PriceTier::KEY_MRP)->create([
            'medicine_id' => $med->id, 'unit_id' => $unit->id, 'qty' => 1, 'price_npr' => '7.00',
        ]);

        $this->expectException(QueryException::class);

        MedicinePrice::factory()->tier(PriceTier::KEY_MRP)->create([
            'medicine_id' => $med->id, 'unit_id' => $unit->id, 'qty' => 1, 'price_npr' => '9.00',
        ]);
    }

    /** The same brand CAN price two different tiers — that is the whole point. */
    public function test_a_brand_can_price_different_tiers(): void
    {
        (new PriceTierSeeder)->run();

        $med = Medicine::factory()->create();
        $unit = Unit::factory()->named('Box')->create();

        MedicinePrice::factory()->tier(PriceTier::KEY_WHOLESALE)->create([
            'medicine_id' => $med->id, 'unit_id' => $unit->id, 'qty' => 100, 'price_npr' => '650.00',
        ]);
        MedicinePrice::factory()->tier(PriceTier::KEY_STOCKIST)->create([
            'medicine_id' => $med->id, 'unit_id' => $unit->id, 'qty' => 100, 'price_npr' => '590.00',
        ]);

        $this->assertSame(2, $med->prices()->count());
    }
}
