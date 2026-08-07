<?php

namespace Tests\Feature\Web;

use App\Models\DocumentType;
use App\Models\MembershipRequest;
use App\Models\MembershipType;
use App\Models\MembershipRequestDocument;
use App\Models\User;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class MembershipRequestDocumentUploadTest extends TestCase
{
    use RefreshDatabase;

    public function test_member_can_reupload_rejected_document(): void
    {
        Storage::fake('private');

        $user = User::factory()->create();
        $membershipType = MembershipType::factory()->create();

        $documentType = DocumentType::factory()->create([
            'allowed_mime' => ['application/pdf'],
            'max_size_kb' => 4096,
        ]);

        $documentType->update(['for_membership_type_ids' => [$membershipType->id]]);

        $request = MembershipRequest::factory()->create([
            'user_id' => $user->id,
            'membership_type_id' => $membershipType->id,
        ]);

        $document = MembershipRequestDocument::query()->create([
            'membership_request_id' => $request->id,
            'document_type_id' => $documentType->id,
            'filepath' => 'membership_requests/'.$request->id.'/old.pdf',
            'original_name' => 'old.pdf',
            'mime_type' => 'application/pdf',
            'filesize' => 500,
            'status' => 'rejected',
            'review_notes' => 'Unreadable copy',
        ]);

        $file = UploadedFile::fake()->create('replacement.pdf', 500, 'application/pdf');

        $this->actingAs($user)
            ->post(route('membership.request.documents.store', $documentType->id), [
                'document' => $file,
            ])
            ->assertRedirect(route('membership.request.show'))
            ->assertSessionHas('status', __('membership.request.document_uploaded_success'));

        $document->refresh();

        $this->assertEquals('pending', $document->status);
        $this->assertNull($document->review_notes);
        $this->assertStringStartsWith('membership_requests/'.$request->id.'/', $document->filepath);
        Storage::disk('private')->assertExists($document->filepath);
    }
}
