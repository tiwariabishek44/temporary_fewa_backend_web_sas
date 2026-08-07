<?php

namespace Database\Factories;

use App\Models\ServiceCategory;
use Illuminate\Database\Eloquent\Factories\Factory;

class ServiceCategoryFactory extends Factory
{
    protected $model = ServiceCategory::class;

    public function definition(): array
    {
        return [
            'name_en' => $this->faker->words(2, true),
            'name_ne' => null,
            'sort_order' => 0,
            'is_active' => true,
        ];
    }
}
