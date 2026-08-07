<?php

namespace Database\Factories;

use App\Models\HomePage;
use App\Models\HomePageStat;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<HomePageStat>
 */
class HomePageStatFactory extends Factory
{
    protected $model = HomePageStat::class;

    public function definition(): array
    {
        return [
            'home_page_id' => HomePage::factory(),
            'stat_value' => $this->faker->numberBetween(10, 500).'+',
            'description_en' => $this->faker->words(2, true),
            'description_ne' => null,
            'order_index' => 10,
            'is_active' => true,
        ];
    }

    public function inactive(): self
    {
        return $this->state(fn () => ['is_active' => false]);
    }
}
