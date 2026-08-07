<?php

namespace Database\Factories;

use App\Models\Download;
use App\Models\File;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Download>
 */
class DownloadFactory extends Factory
{
    protected $model = Download::class;

    public function definition(): array
    {
        return [
            'title_en' => $this->faker->sentence(3),
            'title_ne' => null,
            'description_en' => $this->faker->sentence(),
            'description_ne' => null,
            'file_id' => File::factory(),
            'publish_status' => 'draft',
            'published_at' => null,
            'download_count' => 0,
            'sort_order' => 100,
            'created_by' => null,
            'updated_by' => null,
        ];
    }

    public function published(): self
    {
        return $this->state(fn () => [
            'publish_status' => 'published',
            'published_at' => now(),
        ]);
    }
}
