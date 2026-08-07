<?php

namespace Tests\Feature\Api\V1\Members;

use App\Models\DocumentType;
use App\Models\MembershipRequest;
use App\Models\MembershipRequestDocument;
use App\Models\MembershipType;
use App\Models\User;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class CurrentMembershipRequestDocumentsTest extends TestCase
{
    use RefreshDatabase;

    public function test_show_current_marks_missing_requirements_as_not_uploaded(): void
    {
        Storage::fake('private');

        [$user, $request, $documentType] = $this->makeUserWithRequest();

        $response = $this->actingAs($user, 'sanctum')
            ->getJson('/api/v1/membership/requests/current');

        $response->assertOk()
            ->assertJsonPath('data.request.id', $request->id)
            ->assertJsonPath('data.request.documents.0.document_type_id', $documentType->id)
            ->assertJsonPath('data.request.documents.0.status', 'not_uploaded')
            ->assertJsonPath('data.request.documents.0.id', null)
            ->assertJsonPath('data.request.documents.0.file_url', null);
    }

    public function test_show_current_emits_signed_file_url_and_id_for_uploaded_documents(): void
    {
        Storage::fake('private');

        [$user, $request, $documentType] = $this->makeUserWithRequest();

        $path = 'membership_requests/'.$request->id.'/citizen.pdf';
        Storage::disk('private')->put($path, 'document-bytes');

        $document = MembershipRequestDocument::query()->create([
            'membership_request_id' => $request->id,
            'document_type_id' => $documentType->id,
            'filepath' => $path,
            'original_name' => 'citizen.pdf',
            'mime_type' => 'application/pdf',
            'filesize' => 14,
            'status' => 'pending',
        ]);

        $response = $this->actingAs($user, 'sanctum')
            ->getJson('/api/v1/membership/requests/current');

        $response->assertOk()
            ->assertJsonPath('data.request.documents.0.id', $document->id)
            ->assertJsonPath('data.request.documents.0.status', 'pending')
            ->assertJsonPath('data.request.documents.0.original_name', 'citizen.pdf');

        $fileUrl = $response->json('data.request.documents.0.file_url');
        $this->assertIsString($fileUrl);
        $this->assertStringContainsString('/files/private/'.$path, $fileUrl);
        $this->assertStringContainsString('signature=', $fileUrl);
        $this->assertStringContainsString('uid='.$user->id, $fileUrl);
    }

    /**
     * @return array{0: User, 1: MembershipRequest, 2: DocumentType}
     */
    private function makeUserWithRequest(): array
    {
        $user = User::factory()->create();
        $type = MembershipType::factory()->create([
            'is_active' => true,
        ]);
        $documentType = DocumentType::factory()->create([
            'code' => 'citizenship',
        ]);
        $documentType->update(['for_membership_type_ids' => [$type->id]]);

        $request = MembershipRequest::query()->create([
            'user_id' => $user->id,
            'membership_type_id' => $type->id,
            'status' => 'draft',
            'name' => 'Sample Applicant',
            'email' => $user->email,
            'phone' => '9800000000',
        ]);

        return [$user, $request, $documentType];
    }
}
