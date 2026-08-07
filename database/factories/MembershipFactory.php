<?php

namespace Database\Factories;

use App\Models\Member;
use App\Models\Membership;
use App\Models\MembershipType;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<\App\Models\Membership>
 */
class MembershipFactory extends Factory
{
    protected $model = Membership::class;

    public function definition(): array
    {
        $termStart = $this->faker->dateTimeBetween('-1 year', 'now');
        $termEnd = (clone $termStart)->modify('+12 months');
        $isLifetime = false;

        return [
            'member_id' => Member::factory(),
            'membership_type_id' => MembershipType::factory(),
            'term_start' => $termStart,
            'term_end' => $termEnd,
            'is_lifetime' => $isLifetime,
            'grace_expires_at' => $termEnd ? (clone $termEnd)->modify('+7 days') : null,
            'status' => $this->faker->randomElement(['pending', 'active', 'expired']),
            'approved_by' => null,
            'approved_at' => null,
            'term_generation_source' => 'factory',
        ];
    }

    public function lifetime(): self
    {
        return $this->state(function () {
            $termStart = now();

            return [
                'term_start' => $termStart,
                'term_end' => null,
                'is_lifetime' => true,
                'grace_expires_at' => null,
                'status' => 'active',
            ];
        });
    }
}
