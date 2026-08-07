<?php

namespace Database\Factories;

use App\Models\HomePage;
use App\Models\HomePageBanner;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<HomePageBanner>
 */
class HomePageBannerFactory extends Factory
{
    protected $model = HomePageBanner::class;

    public function definition(): array
    {
        return [
            'home_page_id' => HomePage::factory(),
            'title_en' => $this->faker->sentence(3),
            'title_ne' => null,
            'image_path' => 'placeholders/600_100_paceholder.png',
            'image_alt_en' => $this->faker->sentence(3),
            'image_alt_ne' => null,
            'click_url' => null,
            'weight' => 100,
            'order_index' => 10,
            'is_active' => true,
        ];
    }

    public function inactive(): self
    {
        return $this->state(fn () => ['is_active' => false]);
    }
}
