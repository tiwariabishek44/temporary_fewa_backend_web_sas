<?php

namespace Database\Factories;

use App\Models\HomePage;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<HomePage>
 */
class HomePageFactory extends Factory
{
    protected $model = HomePage::class;

    public function definition(): array
    {
        return [
            'who_title_en' => 'Who We Are',
            'who_title_ne' => 'हाम्रो बारे',
            'who_subtitle_en' => 'Serving our member community',
            'who_subtitle_ne' => 'हाम्रो सदस्य समुदायको सेवामा',
            'who_description_en' => $this->faker->paragraph(),
            'who_description_ne' => null,
            'who_image_path' => 'placeholders/600_100_paceholder.png',
            'who_image_alt_en' => 'Association highlight',
            'who_image_alt_ne' => null,
            'president_title_en' => 'President Message',
            'president_title_ne' => null,
            'president_subtitle_en' => 'Dear members,',
            'president_subtitle_ne' => null,
            'president_body_en' => $this->faker->paragraphs(2, true),
            'president_body_ne' => null,
            'president_photo_path' => 'placeholders/600_100_paceholder.png',
            'president_name_en' => $this->faker->name(),
            'president_name_ne' => null,
            'president_position_en' => 'President',
            'president_position_ne' => null,
            'associates_title_en' => 'Our Associates',
            'associates_title_ne' => null,
            'associates_subtitle_en' => 'Partners in compliance',
            'associates_subtitle_ne' => null,
            'latest_news_title_en' => 'Latest News',
            'latest_news_title_ne' => null,
            'latest_news_cta_en' => 'View all news',
            'latest_news_cta_ne' => null,
            'latest_news_limit' => 3,
            'mobile_app_is_active' => true,
            'mobile_app_title_en' => 'Download our mobile app',
            'mobile_app_title_ne' => 'हाम्रो मोबाइल एप डाउनलोड गर्नुहोस्',
            'mobile_app_body_en' => 'Stay in the loop with renewals, notices, and payments from anywhere.',
            'mobile_app_body_ne' => null,
            'mobile_app_cta_label_en' => 'Download',
            'mobile_app_cta_label_ne' => null,
            'mobile_app_cta_url' => 'https://example.com/app',
            'mobile_app_image_path' => 'placeholders/app-section.png',
            'mobile_app_image_alt_en' => 'Mobile app preview',
            'mobile_app_image_alt_ne' => null,
            'is_published' => true,
        ];
    }

    public function unpublished(): self
    {
        return $this->state(fn () => ['is_published' => false]);
    }
}
