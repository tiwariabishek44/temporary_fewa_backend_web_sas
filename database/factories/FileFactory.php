<?php

namespace Database\Factories;

use App\Models\File;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<File>
 */
class FileFactory extends Factory
{
    protected $model = File::class;

    public function definition(): array
    {
        $filename = 'media-gallery/'.Str::uuid().'.jpg';

        return [
            'disk' => 'public',
            'path' => $filename,
            'original_name' => $this->faker->words(3, true).'.jpg',
            'mime_type' => 'image/jpeg',
            'size' => $this->faker->numberBetween(50_000, 2_000_000),
            'scope' => 'public',
            'collection' => 'media-gallery',
            'meta_json' => [
                'thumbnails' => [],
            ],
        ];
    }
}
