<?php

namespace Database\Factories;

use App\Models\LegalCategory;
use App\Models\LegalDocument;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

class LegalDocumentFactory extends Factory
{
    protected $model = LegalDocument::class;

    public function definition(): array
    {
        $title = $this->faker->unique()->sentence(4);

        return [
            'legal_category_id' => LegalCategory::factory(),
            'slug' => Str::slug($title).'-'.$this->faker->unique()->numberBetween(1, 100000),
            'title_en' => Str::title($title),
            'title_ne' => 'कागजात '.$this->faker->numberBetween(1, 1000),
            'body_en' => '<p>'.$this->faker->paragraph().'</p>',
            'body_ne' => null,
            'status' => 'draft',
            'effective_from' => null,
            'published_at' => null,
            'created_by' => null,
            'updated_by' => null,
        ];
    }

    public function published(): self
    {
        return $this->state(fn () => [
            'status' => 'published',
            'published_at' => now()->subDay(),
        ]);
    }

    public function draft(): self
    {
        return $this->state(fn () => [
            'status' => 'draft',
            'published_at' => null,
        ]);
    }
}
