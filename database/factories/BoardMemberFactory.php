<?php

namespace Database\Factories;

use App\Models\BoardMember;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<\App\Models\BoardMember>
 */
class BoardMemberFactory extends Factory
{
    protected $model = BoardMember::class;

    public function definition(): array
    {
        return [
            'full_name_en' => fake()->name(),
            'full_name_ne' => null,
            'role_title_en' => fake()->jobTitle(),
            'role_title_ne' => null,
            'photo_path' => null,
            'bio_en' => fake()->sentence(10),
            'bio_ne' => null,
            'term_en' => null,
            'term_ne' => null,
            'email' => null,
            'phone' => null,
            'facebook_url' => null,
            'linkedin_url' => null,
            'order_index' => fake()->numberBetween(1, 50),
            'is_active' => true,
            'publish_status' => 'draft',
            'published_at' => null,
        ];
    }
}
