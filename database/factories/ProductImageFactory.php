<?php

namespace Database\Factories;

use App\Models\ProductImage;
use App\Models\ProductListing;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<ProductImage> */
class ProductImageFactory extends Factory
{
    protected $model = ProductImage::class;

    public function definition(): array
    {
        return [
            'product_listing_id' => ProductListing::factory(),
            'image_path' => 'product-listings/0/' . $this->faker->uuid() . '.jpg',
            'is_primary' => false,
            'sort_order' => 0,
        ];
    }
}
