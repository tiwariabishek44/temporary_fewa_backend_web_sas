<?php

namespace Database\Factories;

use App\Models\MembershipRequest;
use App\Models\MembershipType;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<\App\Models\MembershipRequest>
 */
class MembershipRequestFactory extends Factory
{
    protected $model = MembershipRequest::class;

    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'membership_type_id' => MembershipType::factory(),
            'name' => $this->faker->name(),
            'phone' => $this->faker->phoneNumber(),
            'email' => $this->faker->unique()->safeEmail(),
            'pan_number_en' => 'PAN'.$this->faker->numerify('########'),
            'pan_number_ne' => 'प्यान-'.$this->faker->numerify('########'),
            'status' => 'pending_review',
            'payment_status' => 'pending',
            'submitted_at' => now(),
            'status_changed_at' => now(),
            'awaiting_payment_at' => null,
            'needs_more_info_reason' => null,
            'submitted_via' => 'self_service',
            'created_by_admin_id' => null,
            'auto_verified_at' => null,
        ];
    }
}
