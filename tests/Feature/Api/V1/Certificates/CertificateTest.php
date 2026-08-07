<?php

namespace Tests\Feature\Api\V1\Certificates;

use App\Models\CertificateIssue;
use App\Models\CertificateTemplate;
use App\Models\File;
use App\Models\Member;
use App\Models\User;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class CertificateTest extends TestCase
{
    use RefreshDatabase;

    public function test_member_can_list_certificates(): void
    {
        $user = User::factory()->create();
        $member = Member::factory()->create(['user_id' => $user->id]);

        $file = File::query()->create([
            'disk' => 'private',
            'path' => 'testing/certificate.png',
            'original_name' => 'certificate.png',
            'mime_type' => 'image/png',
            'size' => 1000,
            'scope' => 'private',
        ]);

        $template = CertificateTemplate::query()->create([
            'name' => 'Test Template',
            'slug' => 'test-template',
        ]);

        CertificateIssue::query()->create([
            'template_id' => $template->id,
            'member_id' => $member->id,
            'membership_id' => null,
            'issued_by' => null,
            'issued_at' => now(),
            'serial' => 'CERT-001',
            'payload_json' => null,
            'status' => CertificateIssue::STATUS_GENERATED,
            'file_id' => $file->id,
            'visible_to_member' => true,
        ]);

        $response = $this->actingAs($user, 'sanctum')->getJson('/api/v1/certificates');

        $response->assertOk()
            ->assertJsonPath('data.items.0.serial', 'CERT-001');
    }
}
