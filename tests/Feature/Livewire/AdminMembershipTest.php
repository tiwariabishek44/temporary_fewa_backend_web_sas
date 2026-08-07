<?php

namespace Tests\Feature\Livewire;

use App\Events\DocumentReviewed;
use App\Livewire\Admin\Membership\DocumentReview;
use App\Livewire\Admin\Membership\RequestTable;
use App\Models\AdminUser;
use App\Models\DocumentType;
use App\Models\MembershipRequest;
use App\Models\MembershipRequestDocument;
use App\Models\MembershipType;
use Database\Seeders\DocumentTypeSeeder;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class AdminMembershipTest extends TestCase
{
    use RefreshDatabase;

    public function test_request_table_renders_results(): void
    {
        $admin = AdminUser::factory()->create();
        $membershipType = MembershipType::factory()->create(['name_en' => 'Regular']);
        MembershipRequest::factory()->create([
            'name' => 'City Store',
            'membership_type_id' => $membershipType->id,
        ]);

        Livewire::actingAs($admin, 'admin')
            ->test(RequestTable::class)
            ->assertSee('City Store');
    }

    public function test_document_review_can_update_status(): void
    {
        $this->seed(DocumentTypeSeeder::class);
        Storage::fake('private');

        $admin = AdminUser::factory()->create();
        $documentType = DocumentType::first();
        $request = MembershipRequest::factory()->create();

        $document = MembershipRequestDocument::query()->create([
            'membership_request_id' => $request->id,
            'document_type_id' => $documentType->id,
            'filepath' => 'membership_requests/'.$request->id.'/doc.pdf',
            'original_name' => 'doc.pdf',
            'mime_type' => 'application/pdf',
            'filesize' => 1000,
            'status' => 'pending',
        ]);

        Livewire::actingAs($admin, 'admin')
            ->test(DocumentReview::class, ['document' => $document])
            ->set('status', 'approved')
            ->set('reviewNotes', 'Looks good')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('membership_request_documents', [
            'id' => $document->id,
            'status' => 'approved',
            'review_notes' => 'Looks good',
        ]);
    }

    public function test_document_review_dispatches_event(): void
    {
        Event::fake([DocumentReviewed::class]);

        $this->seed(DocumentTypeSeeder::class);
        Storage::fake('private');

        $admin = AdminUser::factory()->create();
        $documentType = DocumentType::first();
        $request = MembershipRequest::factory()->create();

        $document = MembershipRequestDocument::query()->create([
            'membership_request_id' => $request->id,
            'document_type_id' => $documentType->id,
            'filepath' => 'membership_requests/'.$request->id.'/doc.pdf',
            'original_name' => 'doc.pdf',
            'mime_type' => 'application/pdf',
            'filesize' => 1000,
            'status' => 'pending',
        ]);

        Livewire::actingAs($admin, 'admin')
            ->test(DocumentReview::class, ['document' => $document])
            ->set('status', 'rejected')
            ->set('reviewNotes', 'Blurry copy')
            ->call('save')
            ->assertHasNoErrors();

        Event::assertDispatched(DocumentReviewed::class, function ($event) use ($document) {
            return $event->document->is($document->fresh())
                && $event->oldStatus === 'pending'
                && $event->newStatus === 'rejected';
        });
    }
}
