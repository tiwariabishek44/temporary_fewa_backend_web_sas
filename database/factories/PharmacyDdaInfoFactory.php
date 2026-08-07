<?php

namespace Database\Factories;

use App\Models\Member;
use App\Models\PharmacyDdaInfo;
use Illuminate\Database\Eloquent\Factories\Factory;

class PharmacyDdaInfoFactory extends Factory
{
    protected $model = PharmacyDdaInfo::class;

    public function definition(): array
    {
        return [
            'member_id' => Member::factory(),
            'dda_license_no' => 'DDA-LP-'.$this->faker->numerify('####-####'),
            'pharmacist_in_charge_name' => $this->faker->name(),
            'pharmacist_in_charge_phone' => '98'.$this->faker->numerify('########'),
        ];
    }
}
