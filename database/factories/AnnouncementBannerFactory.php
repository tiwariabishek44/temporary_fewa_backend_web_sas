<?php

namespace Database\Factories;

use App\Models\AnnouncementBanner;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AnnouncementBanner>
 */
class AnnouncementBannerFactory extends Factory
{
    protected $model = AnnouncementBanner::class;

    public function definition(): array
    {
        return [
            'title' => $this->faker->sentence(4),
            'image_file_id' => null,
            'pdf_file_id' => null,
            'link_url' => null,
            'is_active' => true,
            'display_order' => $this->faker->numberBetween(0, 100),
            'starts_at' => null,
            'ends_at' => null,
            'created_by' => null,
            'updated_by' => null,
        ];
    }

    /** Set the banner as live (active, within an open window). */
    public function live(): static
    {
        return $this->state(fn (array $attr) => [
            'is_active' => true,
            'starts_at' => null,
            'ends_at' => null,
        ]);
    }

    /** Set the banner as inactive. */
    public function inactive(): static
    {
        return $this->state(fn (array $attr) => ['is_active' => false]);
    }
}
