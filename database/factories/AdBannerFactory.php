<?php

namespace Database\Factories;

use App\Models\AdBanner;
use App\Models\File;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AdBanner>
 */
class AdBannerFactory extends Factory
{
    protected $model = AdBanner::class;

    public function definition(): array
    {
        return [
            'title' => $this->faker->sentence(3),
            'image_file_id' => File::factory(),
            'redirect_url' => 'https://'.$this->faker->domainName(),
            'show_from' => null,
            'show_until' => null,
            'is_active' => true,
            'target_pages' => [AdBanner::PAGE_HOME],
            'show_as_overlay' => false,
            'show_on_web' => true,
            'show_on_mobile' => true,
            'click_count' => 0,
            'impression_count' => 0,
            'dismiss_count' => 0,
            'created_by' => null,
            'updated_by' => null,
        ];
    }

    /** Set the banner as the first-visit overlay. */
    public function overlay(): static
    {
        return $this->state(fn () => [
            'show_as_overlay' => true,
        ]);
    }

    public function inactive(): static
    {
        return $this->state(fn () => ['is_active' => false]);
    }
}
