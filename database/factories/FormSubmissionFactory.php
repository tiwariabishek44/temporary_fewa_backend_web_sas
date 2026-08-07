<?php

namespace Database\Factories;

use App\Models\Form;
use App\Models\FormSubmission;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<FormSubmission>
 */
class FormSubmissionFactory extends Factory
{
    protected $model = FormSubmission::class;

    public function definition(): array
    {
        return [
            'form_id' => Form::factory(),
            'member_id' => null,
            'respondent_phone' => null,
            'respondent_name' => null,
            'answers' => [],
            'ip_address' => null,
            'user_agent' => null,
            'submitted_at' => now(),
        ];
    }
}
