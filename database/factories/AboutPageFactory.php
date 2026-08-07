<?php

namespace Database\Factories;

use App\Models\AboutPage;
use Illuminate\Database\Eloquent\Factories\Factory;

class AboutPageFactory extends Factory
{
    protected $model = AboutPage::class;

    public function definition(): array
    {
        return [
            'banner_title_en' => 'About Us',
            'banner_title_ne' => 'हाम्रो बारे',
            'story_title_en' => 'Our Story',
            'story_body_en' => '<p>'.$this->faker->paragraph(2).'</p>',
            'is_published' => true,
        ];
    }
}
