<?php

namespace Database\Factories;

use App\Models\Medicine;
use App\Models\MedicineClaim;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<MedicineClaim>
 */
class MedicineClaimFactory extends Factory
{
    protected $model = MedicineClaim::class;

    public function definition(): array
    {
        return [
            'medicine_id' => Medicine::factory(),
            // See CompanyClaimFactory: the business is the (id, source) PAIR and
            // the caller must supply a real one.
            'business_listing_id' => 1,
            'business_source' => 'ncda_business_listings',
            'user_id' => User::factory(),
            'business_name' => $this->faker->company(),
            'is_available' => true,
            'status' => MedicineClaim::STATUS_PENDING,
            'submitted_at' => now(),
        ];
    }

    public function approved(): self
    {
        return $this->state([
            'status' => MedicineClaim::STATUS_APPROVED,
            'approved_at' => now(),
        ]);
    }
}
