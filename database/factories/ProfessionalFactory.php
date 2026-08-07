<?php

namespace Database\Factories;

use App\Models\District;
use App\Models\Professional;
use App\Models\ProfessionalCategory;
use App\Models\Province;
use Illuminate\Database\Eloquent\Factories\Factory;

class ProfessionalFactory extends Factory
{
    protected $model = Professional::class;

    public function definition(): array
    {
        // Lazily build a valid province → district hierarchy so factory records
        // satisfy the now-required location FKs (province + district). Reuses any
        // active province/district already present to avoid bloating small fixtures.
        $province = Province::query()->where('is_active', true)->first()
            ?? Province::create(['name_en' => 'Bagmati', 'name_ne' => 'बागमती', 'is_active' => true]);

        $district = District::query()->where('province_id', $province->id)->where('is_active', true)->first()
            ?? District::create([
                'province_id' => $province->id,
                'name_en' => 'Kathmandu',
                'name_ne' => 'काठमाडौं',
                'code' => 'KTM',
                'is_active' => true,
            ]);

        return [
            'professional_category_id' => ProfessionalCategory::factory(),
            'user_id' => null,
            'status' => Professional::STATUS_PENDING,
            'full_name' => $this->faker->name(),
            'email' => $this->faker->unique()->safeEmail(),
            'phone' => $this->faker->phoneNumber(),
            'license_number' => 'LIC-'.$this->faker->unique()->numberBetween(100000, 999999),
            'photo_path' => null,
            'address' => $this->faker->streetAddress(),
            'city' => $this->faker->city(),
            'district' => $district->name_en,
            'province_id' => $province->id,
            'district_id' => $district->id,
            'local_level_id' => null,
            'custom_fields' => null,
        ];
    }

    public function approved(): self
    {
        return $this->state(fn () => [
            'status' => Professional::STATUS_APPROVED,
            'approved_at' => now(),
        ]);
    }

    public function rejected(string $reason = 'Documents missing'): self
    {
        return $this->state(fn () => [
            'status' => Professional::STATUS_REJECTED,
            'rejection_reason' => $reason,
        ]);
    }
}
