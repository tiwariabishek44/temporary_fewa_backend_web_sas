<?php

namespace Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<\App\Models\MemberCategory>
 */
class MemberCategoryFactory extends Factory
{
    public function definition(): array
    {
        $name = fake()->unique()->words(3, true);

        return [
            'slug' => Str::slug($name).'_'.fake()->unique()->numberBetween(1, 1000),
            'name_en' => ucfirst($name),
            'name_ne' => null,
            'order_index' => fake()->numberBetween(0, 50),
            'is_active' => true,
        ];
    }
}
