<?php

namespace Database\Factories;

use App\Models\ProfessionalCategory;
use Illuminate\Database\Eloquent\Factories\Factory;

class ProfessionalCategoryFactory extends Factory
{
    protected $model = ProfessionalCategory::class;

    public function definition(): array
    {
        $name = $this->faker->randomElement(['Pharmacist', 'Doctor', 'Nurse', 'Lab Tech', 'Pharmacy Assistant']);
        return [
            'key' => strtolower(str_replace(' ', '_', $name)) . '_' . $this->faker->unique()->numberBetween(1, 100000),
            'name_en' => $name,
            'name_ne' => null,
            'description_en' => null,
            'position' => 0,
            'is_active' => true,
        ];
    }
}
