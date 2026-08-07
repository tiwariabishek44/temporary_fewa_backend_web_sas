<?php

namespace Database\Factories;

use App\Models\SavingSchemeCategory;
use Illuminate\Database\Eloquent\Factories\Factory;

class SavingSchemeCategoryFactory extends Factory
{
    protected $model = SavingSchemeCategory::class;

    public function definition(): array
    {
        $name = $this->faker->randomElement(['Regular', 'Compulsory', 'Fixed', 'Child', 'Recurring']);

        return [
            'name_en' => $name.' Saving',
            'name_ne' => $name.' बचत',
            'description_en' => null,
            'description_ne' => null,
            'position' => $this->faker->numberBetween(0, 50),
            'is_active' => true,
        ];
    }
}
