<?php

namespace Database\Factories;

use App\Models\Poll;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Poll>
 */
class PollFactory extends Factory
{
    protected $model = Poll::class;

    public function definition(): array
    {
        return [
            'title' => ucfirst(fake()->words(4, true)),
            'description' => fake()->sentence(),
            'status' => Poll::STATUS_PUBLISHED,
            'max_selections' => 1,
            'allow_revote' => false,
            'audience_filters' => ['broadcast' => true],
            'opens_at' => null,
            'closes_at' => null,
            'published_at' => now(),
            'closed_at' => null,
            'created_by_admin_user_id' => null,
        ];
    }

    public function draft(): static
    {
        return $this->state([
            'status' => Poll::STATUS_DRAFT,
            'published_at' => null,
        ]);
    }

    public function published(): static
    {
        return $this->state([
            'status' => Poll::STATUS_PUBLISHED,
            'published_at' => now(),
        ]);
    }

    public function closed(): static
    {
        return $this->state([
            'status' => Poll::STATUS_CLOSED,
            'published_at' => now()->subDay(),
            'closed_at' => now(),
        ]);
    }
}
