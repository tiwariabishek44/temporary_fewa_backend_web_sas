<?php

namespace Database\Factories;

use App\Models\Banner;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Banner>
 */
class BannerFactory extends Factory
{
    protected $model = Banner::class;

    public function definition(): array
    {
        return [
            'title_en' => $this->faker->sentence(3),
            'title_ne' => null,
            'alt_text_en' => $this->faker->sentence(4),
            'alt_text_ne' => null,
            'image_file_id' => null,
            'click_url' => null,
            'click_count' => 0,
            'publish_status' => 'draft',
            'valid_from' => null,
            'valid_to' => null,
            'published_at' => null,
            'created_by' => null,
            'updated_by' => null,
        ];
    }

    public function published(): static
    {
        return $this->state(fn () => [
            'publish_status' => 'published',
            'published_at' => now(),
        ]);
    }

    public function archived(): static
    {
        return $this->state(fn () => [
            'publish_status' => 'archived',
            'published_at' => null,
        ]);
    }
}
