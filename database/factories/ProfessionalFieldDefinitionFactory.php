<?php

namespace Database\Factories;

use App\Models\ProfessionalCategory;
use App\Models\ProfessionalFieldDefinition;
use Illuminate\Database\Eloquent\Factories\Factory;

class ProfessionalFieldDefinitionFactory extends Factory
{
    protected $model = ProfessionalFieldDefinition::class;

    public function definition(): array
    {
        return [
            'professional_category_id' => ProfessionalCategory::factory(),
            'key' => 'field_' . $this->faker->unique()->numberBetween(1, 100000),
            'label_en' => $this->faker->words(2, true),
            'label_ne' => null,
            'type' => 'text',
            'options' => null,
            'required' => false,
            'public_visible' => true,
            'position' => 0,
        ];
    }
}
