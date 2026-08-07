<?php

namespace Database\Factories;

use App\Models\SavingScheme;
use App\Models\SavingSchemeCategory;
use Illuminate\Database\Eloquent\Factories\Factory;

class SavingSchemeFactory extends Factory
{
    protected $model = SavingScheme::class;

    public function definition(): array
    {
        return [
            'saving_scheme_category_id' => SavingSchemeCategory::factory(),
            'name_en' => $this->faker->words(2, true),
            'name_ne' => 'बचत '.$this->faker->numberBetween(1, 999),
            'interest_rate' => $this->faker->randomFloat(2, 4, 14),
            'deposit_terms_en' => '5 years',
            'deposit_terms_ne' => '५ वर्ष',
            'description_en' => $this->faker->sentence(),
            'description_ne' => 'विवरण',
            'status' => 'active',
            'is_published' => true,
            'published_at' => now(),
            'sort_order' => $this->faker->numberBetween(0, 100),
            'created_by_admin_id' => null,
        ];
    }
}
