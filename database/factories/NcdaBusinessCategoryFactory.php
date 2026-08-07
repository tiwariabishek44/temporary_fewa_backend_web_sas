<?php

namespace Database\Factories;

use App\Models\NcdaBusinessCategory;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<NcdaBusinessCategory>
 */
class NcdaBusinessCategoryFactory extends Factory
{
    protected $model = NcdaBusinessCategory::class;

    public function definition(): array
    {
        $name = $this->faker->unique()->words(2, true);

        return [
            'name_en' => ucwords($name),
            'name_ne' => ucwords($name).' (NE)',
            'slug' => Str::slug($name).'-'.Str::lower(Str::random(4)),
            'is_active' => true,
        ];
    }

    public function inactive(): self
    {
        return $this->state(['is_active' => false]);
    }
}
