<?php

namespace Database\Factories;

use App\Models\AboutPage;
use App\Models\AboutPageFaq;
use Illuminate\Database\Eloquent\Factories\Factory;

class AboutPageFaqFactory extends Factory
{
    protected $model = AboutPageFaq::class;

    public function definition(): array
    {
        // Suffix keys route into the canonical JSON bases via HasTranslatableJson.
        return [
            'about_page_id' => AboutPage::factory(),
            'question_en' => $this->faker->sentence(6).'?',
            'question_ne' => null,
            'answer_en' => $this->faker->paragraph(2),
            'answer_ne' => null,
            'order_index' => 100,
            'is_active' => true,
        ];
    }
}
