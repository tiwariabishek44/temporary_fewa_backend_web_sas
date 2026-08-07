<?php

namespace Database\Factories;

use App\Models\IdCardTemplate;
use App\Models\Member;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<\App\Models\IdCardIssue>
 */
class IdCardIssueFactory extends Factory
{
    public function definition(): array
    {
        return [
            'template_id' => IdCardTemplate::factory(),
            'recipient_type' => 'member',
            'recipient_id' => Member::factory(),
            'serial' => sprintf('IDC-%s-%s', now()->format('Ymd'), Str::upper(Str::random(5))),
            'payload_json' => ['name' => $this->faker->name()],
            'status' => 'draft',
            'render_status' => 'pending',
            'visible_to_member' => true,
        ];
    }
}
