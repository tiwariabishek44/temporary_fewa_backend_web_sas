<?php

namespace Database\Factories;

use App\Models\Activity;
use App\Models\ActivityCategory;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Activity>
 */
class ActivityFactory extends Factory
{
    protected $model = Activity::class;

    public function definition(): array
    {
        $title = $this->faker->sentence(4);

        return [
            'activity_category_id' => null,
            'title_en' => $title,
            'title_ne' => null,
            'slug' => Str::slug($title).'-'.$this->faker->unique()->numerify('####'),
            'description_en' => $this->faker->paragraph(),
            'description_ne' => null,
            'event_date' => $this->faker->dateTimeBetween('-6 months', '+3 months')->format('Y-m-d'),
            'banner_file_id' => null,
            'is_published' => false,
            'is_example' => false,
            'sort_order' => 0,
            'created_by' => null,
        ];
    }

    /** State: mark as published. */
    public function published(): static
    {
        return $this->state(fn (array $attributes) => [
            'is_published' => true,
        ]);
    }

    /** State: mark as an example/placeholder row. */
    public function example(): static
    {
        return $this->state(fn (array $attributes) => [
            'is_example' => true,
            'is_published' => true,
        ]);
    }

    /** State: create and attach an ActivityCategory. */
    public function withCategory(): static
    {
        return $this->state(fn (array $attributes) => [
            'activity_category_id' => ActivityCategory::factory(),
        ]);
    }
}
