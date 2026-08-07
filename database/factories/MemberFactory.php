<?php

namespace Database\Factories;

use App\Models\MembershipType;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<\App\Models\Member>
 */
class MemberFactory extends Factory
{
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'membership_type_id' => MembershipType::factory(),
            'is_active' => true,
            'account_source' => 'self_service',
            'profile_photo_path' => 'placeholders/samle-profile-picture.jpeg',
            'is_lifetime' => false,
        ];
    }
}
