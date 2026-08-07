<?php

namespace Database\Factories;

use App\Models\File;
use App\Models\MediaAlbum;
use App\Models\MediaItem;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<MediaItem>
 */
class MediaItemFactory extends Factory
{
    protected $model = MediaItem::class;

    public function definition(): array
    {
        return [
            'media_album_id' => MediaAlbum::factory(),
            'file_id' => File::factory(),
            'title_en' => $this->faker->sentence(3),
            'title_ne' => null,
            'caption_en' => $this->faker->sentence(),
            'caption_ne' => null,
            'order_index' => $this->faker->numberBetween(1, 999),
            'is_active' => true,
        ];
    }

    public function inactive(): self
    {
        return $this->state(fn (): array => ['is_active' => false]);
    }
}
