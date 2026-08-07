<?php

namespace Database\Factories;

use App\Models\CertificateTemplate;
use App\Models\Member;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<\App\Models\CertificateIssue>
 */
class CertificateIssueFactory extends Factory
{
    public function definition(): array
    {
        return [
            'template_id' => CertificateTemplate::factory(),
            'member_id' => Member::factory(),
            'serial' => sprintf('CERT-%s-%s', now()->format('Ymd'), Str::upper(Str::random(5))),
            'payload_json' => ['recipient_name' => $this->faker->name()],
            'status' => 'draft',
            'render_status' => 'pending',
            'visible_to_member' => true,
        ];
    }
}
