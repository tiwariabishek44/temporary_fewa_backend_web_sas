<?php

namespace Database\Factories;

use App\Models\ContactPage;
use Illuminate\Database\Eloquent\Factories\Factory;

class ContactPageFactory extends Factory
{
    protected $model = ContactPage::class;

    public function definition(): array
    {
        return [
            'banner_title_en' => 'Contact Us',
            'banner_title_ne' => 'सम्पर्क गर्नुहोस्',
            'is_published' => true,
        ];
    }
}
