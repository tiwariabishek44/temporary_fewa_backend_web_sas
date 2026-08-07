<?php

namespace Database\Factories;

use App\Models\AvailabilitySubmission;
use Illuminate\Database\Eloquent\Factories\Factory;

class AvailabilitySubmissionFactory extends Factory
{
    protected $model = AvailabilitySubmission::class;

    public function definition(): array
    {
        return [
            'business_source' => 'business_listings',
            'business_id' => $this->faker->unique()->numberBetween(1, 99999),
            'user_id' => null,
            'business_name' => $this->faker->company(),
            'district_id' => null,
            'is_available' => null,
            'custom_fields' => null,
            'pending' => null,
            'status' => 'pending',
            'is_published' => false,
        ];
    }
}
