<?php

namespace Database\Factories;

use App\Models\FoundingMember;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<\App\Models\FoundingMember>
 */
class FoundingMemberFactory extends Factory
{
    protected $model = FoundingMember::class;

    public function definition(): array
    {
        return [
            'full_name_en' => fake()->name(),
            'full_name_ne' => null,
            'photo_path' => null,
            'bio_en' => fake()->sentence(10),
            'bio_ne' => null,
            'order_index' => fake()->numberBetween(1, 50),
            'is_active' => true,
            'publish_status' => 'draft',
            'published_at' => null,
        ];
    }
}
