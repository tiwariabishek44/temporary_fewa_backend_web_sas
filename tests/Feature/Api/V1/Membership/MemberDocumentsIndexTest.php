<?php

namespace Tests\Feature\Api\V1\Membership;

use App\Models\DocumentType;
use App\Models\File;
use App\Models\Member;
use App\Models\MemberDocument;
use App\Models\Membership;
use App\Models\MembershipType;
use App\Models\User;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class MemberDocumentsIndexTest extends TestCase
{
    use RefreshDatabase;

    public function test_index_marks_missing_requirements_as_not_uploaded(): void
    {
        Storage::fake('private');

        [$user, $membership, $documentType] = $this->makeActiveMember();

        $response = $this->actingAs($user, 'sanctum')
            ->getJson('/api/v1/membership/documents?membership_id='.$membership->id);

        $response->assertOk()
            ->assertJsonPath('data.documents.0.document_type_id', $documentType->id)
            ->assertJsonPath('data.documents.0.status', 'not_uploaded')
            ->assertJsonPath('data.documents.0.id', null)
            ->assertJsonPath('data.documents.0.file_url', null);
    }

    public function test_index_emits_signed_file_url_and_id_for_uploaded_documents(): void
    {
        Storage::fake('private');

        [$user, $membership, $documentType] = $this->makeActiveMember();

        $file = File::factory()->create([
            'disk' => 'private',
            'path' => 'uploads/member_document/'.Str::uuid()->toString().'.pdf',
            'scope' => 'private',
            'collection' => 'member_document',
        ]);
        Storage::disk('private')->put($file->path, 'document-bytes');

        $document = MemberDocument::query()->create([
            'membership_id' => $membership->id,
            'document_type_id' => $documentType->id,
            'file_id' => $file->id,
            'status' => 'pending',
            'uploaded_by' => $user->id,
        ]);

        $response = $this->actingAs($user, 'sanctum')
            ->getJson('/api/v1/membership/documents?membership_id='.$membership->id);

        $response->assertOk()
            ->assertJsonPath('data.documents.0.id', $document->id)
            ->assertJsonPath('data.documents.0.status', 'pending')
            ->assertJsonPath('data.documents.0.file_id', $file->id);

        $fileUrl = $response->json('data.documents.0.file_url');
        $this->assertIsString($fileUrl);
        $this->assertStringContainsString('/files/private/'.$file->path, $fileUrl);
        $this->assertStringContainsString('signature=', $fileUrl);
        $this->assertStringContainsString('uid='.$user->id, $fileUrl);
    }

    /**
     * @return array{0: User, 1: Membership, 2: DocumentType}
     */
    private function makeActiveMember(): array
    {
        $user = User::factory()->create(['is_member' => true]);
        $type = MembershipType::factory()->create(['is_active' => true]);
        $member = Member::factory()->create([
            'user_id' => $user->id,
            'membership_type_id' => $type->id,
        ]);
        $membership = Membership::factory()->create([
            'member_id' => $member->id,
            'membership_type_id' => $type->id,
            'status' => 'active',
        ]);

        $documentType = DocumentType::factory()->create([
            'code' => 'citizenship',
        ]);
        $documentType->update(['for_membership_type_ids' => [$type->id]]);

        return [$user, $membership, $documentType];
    }
}
