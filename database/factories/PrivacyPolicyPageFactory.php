<?php

namespace Database\Factories;

use App\Models\PrivacyPolicyPage;
use Illuminate\Database\Eloquent\Factories\Factory;

class PrivacyPolicyPageFactory extends Factory
{
    protected $model = PrivacyPolicyPage::class;

    public function definition(): array
    {
        // Suffix keys route into the canonical JSON bases via HasTranslatableJson.
        return [
            'banner_title_en' => 'Privacy Policy',
            'banner_title_ne' => 'गोपनीयता नीति',
            'banner_subtitle_en' => null,
            'banner_subtitle_ne' => null,
            'is_published' => true,
        ];
    }
}
