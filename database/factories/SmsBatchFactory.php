<?php

namespace Database\Factories;

use App\Models\AdminUser;
use App\Models\SmsBatch;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<SmsBatch>
 */
class SmsBatchFactory extends Factory
{
    protected $model = SmsBatch::class;

    public function definition(): array
    {
        return [
            'uuid' => (string) Str::uuid(),
            'created_by' => AdminUser::factory(),
            'message_template' => 'Namaste {{name}}, welcome to FewaOMS.',
            'filters_snapshot' => [],
            'manual_recipient_ids' => null,
            'status' => SmsBatch::STATUS_QUEUED,
            'total_recipients' => 0,
            'sent_count' => 0,
            'failed_count' => 0,
            'skipped_count' => 0,
            'queued_at' => now(),
        ];
    }

    public function completed(): self
    {
        return $this->state(function () {
            return [
                'status' => SmsBatch::STATUS_COMPLETED,
                'completed_at' => now(),
            ];
        });
    }
}
