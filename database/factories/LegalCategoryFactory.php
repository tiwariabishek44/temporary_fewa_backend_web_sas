<?php

namespace Database\Factories;

use App\Models\LegalCategory;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

class LegalCategoryFactory extends Factory
{
    protected $model = LegalCategory::class;

    public function definition(): array
    {
        $name = $this->faker->unique()->words(3, true);

        return [
            'slug' => Str::slug($name).'-'.$this->faker->unique()->numberBetween(1, 100000),
            'name_en' => Str::title($name),
            'name_ne' => 'श्रेणी '.$this->faker->numberBetween(1, 1000),
            'description_en' => $this->faker->sentence(),
            'description_ne' => null,
            'sort_order' => 0,
            'is_active' => true,
        ];
    }

    public function inactive(): self
    {
        return $this->state(fn () => ['is_active' => false]);
    }
}
