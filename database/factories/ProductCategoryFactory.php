<?php

namespace Database\Factories;

use App\Models\ProductCategory;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<ProductCategory> */
class ProductCategoryFactory extends Factory
{
    protected $model = ProductCategory::class;

    public function definition(): array
    {
        return [
            'name_en' => $this->faker->unique()->words(2, true),
            'name_ne' => null,
            'sort_order' => 10,
            'is_active' => true,
        ];
    }
}
