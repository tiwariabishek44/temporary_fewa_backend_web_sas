<?php

namespace Database\Factories;

use App\Models\SmsBatch;
use App\Models\SmsBatchRecipient;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SmsBatchRecipient>
 */
class SmsBatchRecipientFactory extends Factory
{
    protected $model = SmsBatchRecipient::class;

    public function definition(): array
    {
        return [
            'sms_batch_id' => SmsBatch::factory(),
            'user_id' => User::factory(),
            'phone' => '98'.$this->faker->numerify('########'),
            'name_snapshot' => $this->faker->name(),
            'message_body' => 'Namaste {{name}}, welcome!',
            'status' => SmsBatchRecipient::STATUS_PENDING,
            'queued_at' => now(),
        ];
    }

    public function sent(): self
    {
        return $this->state(fn () => [
            'status' => SmsBatchRecipient::STATUS_SENT,
            'sent_at' => now(),
        ]);
    }

    public function failed(): self
    {
        return $this->state(fn () => [
            'status' => SmsBatchRecipient::STATUS_FAILED,
            'error_message' => 'Provider error',
        ]);
    }
}
