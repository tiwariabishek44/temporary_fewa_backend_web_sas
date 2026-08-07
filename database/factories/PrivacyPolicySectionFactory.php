<?php

namespace Database\Factories;

use App\Models\PrivacyPolicyPage;
use App\Models\PrivacyPolicySection;
use Illuminate\Database\Eloquent\Factories\Factory;

class PrivacyPolicySectionFactory extends Factory
{
    protected $model = PrivacyPolicySection::class;

    public function definition(): array
    {
        // Suffix keys route into the canonical JSON bases via HasTranslatableJson.
        return [
            'privacy_policy_page_id' => PrivacyPolicyPage::factory(),
            'title_en' => $this->faker->sentence(3),
            'title_ne' => null,
            'body_en' => '<p>'.$this->faker->paragraph(2).'</p>',
            'body_ne' => null,
            'order_index' => 100,
            'is_active' => true,
        ];
    }
}
