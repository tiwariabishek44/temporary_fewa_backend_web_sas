<?php

namespace Database\Factories;

use App\Models\Training;
use App\Models\TrainingEnrollment;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

class TrainingEnrollmentFactory extends Factory
{
    protected $model = TrainingEnrollment::class;

    public function definition(): array
    {
        return [
            'training_id' => Training::factory(),
            'user_id' => User::factory(),
            'member_id' => null,
            'enrolled_at' => now(),
            'completed_at' => null,
            'certificate_issue_id' => null,
        ];
    }

    public function completed(): self
    {
        return $this->state(fn () => ['completed_at' => now()]);
    }
}
