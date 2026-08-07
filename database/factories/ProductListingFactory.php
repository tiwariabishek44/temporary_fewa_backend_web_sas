<?php
// database/factories/ProductListingFactory.php
namespace Database\Factories;

use App\Models\BusinessListing;
use App\Models\ProductListing;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<ProductListing> */
class ProductListingFactory extends Factory
{
    protected $model = ProductListing::class;

    public function definition(): array
    {
        return [
            'business_listing_id' => BusinessListing::factory(),
            'product_category_id' => null,
            'name' => $this->faker->words(3, true),
            'description' => $this->faker->sentence(),
            'price' => $this->faker->randomFloat(2, 50, 5000),
            'is_negotiable' => false,
            'is_available' => true,
            'status' => ProductListing::STATUS_PENDING,
            'submitted_at' => now(),
            'sort_order' => 0,
        ];
    }

    public function pending(): static
    {
        return $this->state(fn () => ['status' => ProductListing::STATUS_PENDING]);
    }

    public function active(): static
    {
        return $this->state(fn () => ['status' => ProductListing::STATUS_ACTIVE, 'approved_at' => now()]);
    }
}
