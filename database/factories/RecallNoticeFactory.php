<?php

namespace Database\Factories;

use App\Models\AdminUser;
use App\Models\RecallNotice;
use Illuminate\Database\Eloquent\Factories\Factory;

class RecallNoticeFactory extends Factory
{
    protected $model = RecallNotice::class;

    public function definition(): array
    {
        return [
            'title_en' => $this->faker->sentence(4),
            'title_ne' => $this->faker->sentence(4),
            'description_en' => $this->faker->paragraph(),
            'description_ne' => $this->faker->paragraph(),
            'status' => 'draft',
            'created_by_admin_id' => AdminUser::factory(),
        ];
    }

    public function published(): static
    {
        return $this->state(fn () => [
            'status' => 'published',
            'audience_scope_at_publish' => 'registered',
            'published_at' => now(),
        ]);
    }

    public function withdrawn(): static
    {
        return $this->published()->state(fn () => [
            'status' => 'withdrawn',
            'withdrawn_at' => now(),
            'withdrawn_reason' => 'data correction',
        ]);
    }
}
