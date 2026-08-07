<?php

namespace Database\Factories;

use App\Models\News;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<News>
 */
class NewsFactory extends Factory
{
    protected $model = News::class;

    public function definition(): array
    {
        $title = $this->faker->sentence(6);

        return [
            'title_en' => $title,
            'title_ne' => null,
            'slug' => Str::slug($title).'-'.$this->faker->unique()->numerify('####'),
            'summary_en' => $this->faker->paragraph(),
            'summary_ne' => null,
            'body_en' => $this->faker->paragraphs(3, true),
            'body_ne' => null,
            'publish_status' => 'draft',
            'is_featured' => false,
            'published_at' => null,
            'author_id' => null,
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
