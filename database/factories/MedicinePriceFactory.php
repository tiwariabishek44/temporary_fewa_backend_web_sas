<?php

namespace Database\Factories;

use App\Models\Medicine;
use App\Models\MedicinePrice;
use App\Models\PriceTier;
use App\Models\Unit;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<MedicinePrice>
 */
class MedicinePriceFactory extends Factory
{
    protected $model = MedicinePrice::class;

    public function definition(): array
    {
        return [
            'medicine_id' => Medicine::factory(),
            'tier_id' => fn () => $this->tierId(PriceTier::KEY_MRP),
            'unit_id' => Unit::factory(),
            'qty' => 1,
            'price_npr' => $this->faker->randomFloat(2, 5, 500),
        ];
    }

    /** Pin the row to a fixed tier by key ('mrp', 'retail', …). */
    public function tier(string $key): static
    {
        return $this->state(fn () => ['tier_id' => $this->tierId($key)]);
    }

    /**
     * The tiers are a fixed, seeded set — create the row on demand so a test
     * that never ran PriceTierSeeder still works.
     */
    private function tierId(string $key): int
    {
        $labels = [
            PriceTier::KEY_STOCKIST => ['Stockist', 1],
            PriceTier::KEY_DISTRIBUTOR => ['Distributor', 2],
            PriceTier::KEY_WHOLESALE => ['Wholesale', 3],
            PriceTier::KEY_RETAIL => ['Retail', 4],
            PriceTier::KEY_MRP => ['MRP', 5],
        ];

        [$label, $sort] = $labels[$key];

        return (int) PriceTier::query()->firstOrCreate(
            ['key' => $key],
            ['label' => $label, 'sort_order' => $sort],
        )->id;
    }
}
