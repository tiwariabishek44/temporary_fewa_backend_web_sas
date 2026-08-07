<?php

namespace Database\Factories;

use App\Models\TrainingCategory;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

class TrainingCategoryFactory extends Factory
{
    protected $model = TrainingCategory::class;

    public function definition(): array
    {
        $name = $this->faker->unique()->words(2, true);

        return [
            'name_en' => ucwords($name),
            'name_ne' => null,
            'slug' => Str::slug($name).'-'.$this->faker->unique()->randomNumber(4),
            'description_en' => $this->faker->sentence(),
            'description_ne' => null,
            'order_index' => 0,
            'is_active' => true,
        ];
    }
}
