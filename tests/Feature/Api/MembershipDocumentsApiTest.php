<?php

namespace Tests\Feature\Api;

use App\Models\DocumentType;
use App\Models\Member;
use App\Models\Membership;
use App\Models\MembershipType;
use App\Models\User;
use Database\Seeders\DocumentTypeSeeder;
use Database\Seeders\MembershipTypeSeeder;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class MembershipDocumentsApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_member_lists_and_uploads_documents(): void
    {
        Storage::fake('private');

        $this->seed([DocumentTypeSeeder::class, MembershipTypeSeeder::class]);

        $user = User::factory()->create();
        $membershipType = MembershipType::firstOrFail();

        $member = Member::factory()->create([
            'user_id' => $user->id,
            'membership_type_id' => $membershipType->id,
        ]);

        $membership = Membership::factory()->create([
            'member_id' => $member->id,
            'membership_type_id' => $membershipType->id,
            'status' => 'active',
            'term_start' => now()->subMonth(),
            'term_end' => now()->addMonth(),
        ]);

        $requirementsResponse = $this->actingAs($user, 'sanctum')->getJson('/api/v1/membership/documents');

        $requirementsResponse->assertOk()
            ->assertJsonPath('data.membership_id', $membership->id)
            ->assertJsonStructure(['data' => ['documents']]);

        $documentType = DocumentType::query()->firstOrFail();

        $fileResponse = $this->actingAs($user, 'sanctum')->post('/api/v1/files', [
            'file' => UploadedFile::fake()->create('citizenship.pdf', 200, 'application/pdf'),
            'collection' => 'member_document',
        ]);

        $fileResponse->assertCreated();
        $fileId = $fileResponse->json('data.file.id');

        $storeResponse = $this->actingAs($user, 'sanctum')->postJson('/api/v1/membership/documents', [
            'document_type_code' => $documentType->code,
            'file_id' => $fileId,
        ]);

        $storeResponse->assertCreated()
            ->assertJsonPath('data.document.code', $documentType->code);

        $this->assertDatabaseHas('member_documents', [
            'membership_id' => $membership->id,
            'document_type_id' => $documentType->id,
            'file_id' => $fileId,
        ]);
    }
}
