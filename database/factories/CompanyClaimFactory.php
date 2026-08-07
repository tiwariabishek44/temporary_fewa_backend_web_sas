<?php

namespace Database\Factories;

use App\Models\Company;
use App\Models\CompanyClaim;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CompanyClaim>
 */
class CompanyClaimFactory extends Factory
{
    protected $model = CompanyClaim::class;

    public function definition(): array
    {
        return [
            'company_id' => Company::factory(),
            // No FK — the business is the (id, source) PAIR. Tests must pass a
            // REAL listing id together with the source it lives in; a factory
            // cannot pick for them, because which directory table is correct
            // depends on the tenant's fork.
            'business_listing_id' => 1,
            'business_source' => 'ncda_business_listings',
            'user_id' => User::factory(),
            'business_name' => $this->faker->company(),
            'status' => CompanyClaim::STATUS_PENDING,
            'submitted_at' => now(),
        ];
    }

    public function approved(): self
    {
        return $this->state([
            'status' => CompanyClaim::STATUS_APPROVED,
            'approved_at' => now(),
        ]);
    }
}
