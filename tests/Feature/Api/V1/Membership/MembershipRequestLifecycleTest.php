<?php

namespace Tests\Feature\Api\V1\Membership;

use App\Models\DocumentType;
use App\Models\MembershipRequest;
use App\Models\MembershipRequestDocument;
use App\Models\MembershipType;
use App\Models\User;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class MembershipRequestLifecycleTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_can_create_update_submit_and_cancel_membership_request(): void
    {
        Storage::fake('private');

        $user = User::factory()->create();
        $type = MembershipType::factory()->create([
            'is_active' => true,
            'name_en' => 'Regular',
            'default_renewal_charge' => 5000,
            'period_months' => 12,
        ]);

        $documentType = DocumentType::factory()->create([
            'code' => 'citizenship',
        ]);

        $documentType->update(['for_membership_type_ids' => [$type->id]]);

        $payload = [
            'membership_type_id' => $type->id,
            'phone' => '9800000000',
        ];

        $createResponse = $this->actingAs($user, 'sanctum')
            ->postJson('/api/v1/membership/requests', $payload);

        $createResponse->assertCreated()
            ->assertJsonPath('data.membership_request.status', 'draft');

        $membershipRequestId = $createResponse->json('data.membership_request.id');
        $membershipRequest = MembershipRequest::findOrFail($membershipRequestId);

        $updateResponse = $this->actingAs($user, 'sanctum')
            ->patchJson("/api/v1/membership/requests/{$membershipRequestId}", [
                'name' => 'Updated Applicant',
            ]);

        $updateResponse->assertOk()
            ->assertJsonPath('data.membership_request.name', 'Updated Applicant');

        MembershipRequestDocument::query()->create([
            'membership_request_id' => $membershipRequestId,
            'document_type_id' => $documentType->id,
            'filepath' => 'membership_requests/'.$membershipRequestId.'/document.pdf',
            'original_name' => 'document.pdf',
            'mime_type' => 'application/pdf',
            'filesize' => 1234,
            'status' => 'pending',
        ]);

        $submitResponse = $this->actingAs($user, 'sanctum')
            ->postJson("/api/v1/membership/requests/{$membershipRequestId}/submit");

        $submitResponse->assertOk()
            ->assertJsonPath('data.membership_request.status', 'pending_review')
            ->assertJsonPath('data.membership_request.submitted_at', fn ($value) => ! empty($value));

        $cancelResponse = $this->actingAs($user, 'sanctum')
            ->deleteJson("/api/v1/membership/requests/{$membershipRequestId}", [
                'reason' => 'No longer needed',
            ]);

        $cancelResponse->assertOk()
            ->assertJsonPath('data.membership_request.status', 'cancelled');

        $this->actingAs($user, 'sanctum')
            ->postJson('/api/v1/membership/requests', $payload)
            ->assertCreated();
    }

    public function test_user_cannot_create_second_request_when_one_pending(): void
    {
        $user = User::factory()->create();
        $type = MembershipType::factory()->create([
            'is_active' => true,
            'default_renewal_charge' => 1000,
            'period_months' => 12,
        ]);
        DocumentType::factory()->create();

        $this->actingAs($user, 'sanctum')
            ->postJson('/api/v1/membership/requests', [
                'membership_type_id' => $type->id,
                'phone' => '9800000001',
            ])
            ->assertCreated();

        $this->actingAs($user, 'sanctum')
            ->postJson('/api/v1/membership/requests', [
                'membership_type_id' => $type->id,
                'phone' => '9800000002',
            ])
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'VALIDATION_ERROR');
    }
}
