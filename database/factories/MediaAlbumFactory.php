<?php

namespace Database\Factories;

use App\Models\MediaAlbum;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<MediaAlbum>
 */
class MediaAlbumFactory extends Factory
{
    protected $model = MediaAlbum::class;

    public function definition(): array
    {
        return [
            'title_en' => $this->faker->sentence(3),
            'title_ne' => null,
            'description_en' => $this->faker->paragraph(),
            'description_ne' => null,
            'publish_status' => 'draft',
            'published_at' => null,
            'is_featured' => false,
            'order_index' => $this->faker->numberBetween(1, 999),
        ];
    }

    public function published(): self
    {
        return $this->state(function (): array {
            return [
                'publish_status' => 'published',
                'published_at' => now(),
            ];
        });
    }

    public function featured(): self
    {
        return $this->state(function (): array {
            return [
                'is_featured' => true,
            ];
        });
    }
}
