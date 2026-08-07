<?php

namespace Database\Factories;

use App\Models\Training;
use App\Models\TrainingCategory;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

class TrainingFactory extends Factory
{
    protected $model = Training::class;

    public function definition(): array
    {
        $title = $this->faker->unique()->sentence(4);

        return [
            'training_category_id' => TrainingCategory::factory(),
            'title_en' => rtrim($title, '.'),
            'title_ne' => null,
            'slug' => Str::slug($title).'-'.$this->faker->unique()->randomNumber(4),
            'summary_en' => $this->faker->sentence(),
            'summary_ne' => null,
            'description_en' => $this->faker->paragraph(),
            'description_ne' => null,
            'cover_image_path' => null,
            'access_tier' => Training::TIER_MEMBER,
            'certificate_template_id' => null,
            'is_published' => true,
            'published_at' => now()->subDay(),
            'order_index' => 0,
        ];
    }

    public function unpublished(): self
    {
        return $this->state(fn () => [
            'is_published' => false,
            'published_at' => null,
        ]);
    }

    public function public(): self
    {
        return $this->state(fn () => ['access_tier' => Training::TIER_PUBLIC]);
    }

    public function registered(): self
    {
        return $this->state(fn () => ['access_tier' => Training::TIER_REGISTERED]);
    }
}
