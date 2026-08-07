<?php

namespace Database\Factories;

use App\Models\AdrReport;
use App\Models\Member;
use Illuminate\Database\Eloquent\Factories\Factory;

class AdrReportFactory extends Factory
{
    protected $model = AdrReport::class;

    public function definition(): array
    {
        $year = now()->year;
        $seq = $this->faker->unique()->numberBetween(1, 999999);

        return [
            'tracking_id' => sprintf('ADR-%d-%06d', $year, $seq),
            'member_id' => Member::factory(),
            'status' => 'submitted',
            'submitted_at' => now(),
            'patient_initials' => $this->faker->lexify('???'),
            'patient_age' => $this->faker->numberBetween(1, 95),
            'patient_gender' => $this->faker->randomElement(['male', 'female', 'other']),
            'patient_weight_kg' => $this->faker->randomFloat(2, 3, 150),
            'drug_name' => $this->faker->randomElement(['Paracetamol', 'Amoxicillin', 'Ibuprofen', 'Cetirizine']),
            'drug_strength_dose' => $this->faker->randomElement(['250 mg', '500 mg', '5 ml']),
            'drug_route' => 'oral',
            'reaction_description' => $this->faker->paragraph(),
            'seriousness' => 'non_serious',
            'pharmacy_name_snapshot' => $this->faker->company().' Pharmacy',
            'dda_license_snapshot' => 'DDA-LP-'.$this->faker->numerify('####-####'),
        ];
    }

    public function reviewed(): static
    {
        return $this->state(fn () => ['status' => 'reviewed', 'reviewed_at' => now()]);
    }

    public function underReview(): static
    {
        return $this->state(fn () => ['status' => 'under_review']);
    }
}
