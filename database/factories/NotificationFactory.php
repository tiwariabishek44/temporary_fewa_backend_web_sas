<?php

namespace Database\Factories;

use App\Models\Notification;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

class NotificationFactory extends Factory
{
    protected $model = Notification::class;

    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'topic' => null,
            'type' => fake()->randomElement(['membership_status', 'invoice_issued', 'payment_status', 'notice_published']),
            'title_en' => fake()->sentence(),
            'title_ne' => 'परीक्षण सूचना',
            'body_en' => fake()->paragraph(),
            'body_ne' => 'यो एक परीक्षण सूचना हो।',
            'link' => fake()->optional()->url(),
            'channel_mask' => 3, // in-app + push
            'scheduled_at' => null,
            'sent_at' => now(),
            'created_by' => null,
        ];
    }

    public function broadcast(): self
    {
        return $this->state(fn (array $attributes) => [
            'user_id' => null,
            'type' => 'notice_published',
        ]);
    }

    public function scheduled(): self
    {
        return $this->state(fn (array $attributes) => [
            'scheduled_at' => now()->addHours(2),
            'sent_at' => null,
        ]);
    }
}
