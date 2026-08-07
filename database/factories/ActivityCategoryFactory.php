<?php

namespace Database\Factories;

use App\Models\ActivityCategory;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<ActivityCategory>
 */
class ActivityCategoryFactory extends Factory
{
    protected $model = ActivityCategory::class;

    public function definition(): array
    {
        $name = $this->faker->words(2, true);

        return [
            'name_en' => $name,
            'name_ne' => null,
            'slug' => Str::slug($name).'-'.$this->faker->unique()->numerify('####'),
            'description_en' => $this->faker->sentence(),
            'description_ne' => null,
            'sort_order' => 0,
            'is_active' => true,
        ];
    }
}
