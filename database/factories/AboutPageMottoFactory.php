<?php

namespace Database\Factories;

use App\Models\AboutPage;
use App\Models\AboutPageMotto;
use Illuminate\Database\Eloquent\Factories\Factory;

class AboutPageMottoFactory extends Factory
{
    protected $model = AboutPageMotto::class;

    public function definition(): array
    {
        // Suffix keys route into the canonical JSON bases via HasTranslatableJson.
        return [
            'about_page_id' => AboutPage::factory(),
            'title_en' => $this->faker->sentence(3),
            'title_ne' => null,
            'description_en' => $this->faker->paragraph(2),
            'description_ne' => null,
            'order_index' => 100,
            'is_active' => true,
        ];
    }
}
