<?php

namespace Tests\Feature\Admin\Membership;

use App\Livewire\Admin\Membership\DocumentReview;
use App\Models\AdminUser;
use App\Models\MembershipRequest;
use App\Models\MembershipType;
use App\Models\Permission;
use App\Models\User;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * BUG 2 — document-review.blade.php null document type 500.
 *
 * Same orphan-document-type class fixed by PR#210 for request-detail.blade.php.
 * On prod the document_types table can be empty while MembershipRequestDocument
 * rows still point at long-gone type ids, so $document->documentType resolves to
 * null. The document-review view dereferenced $document->documentType->name_en
 * and 500'd. The view must render regardless, using the localized "Document"
 * fallback label.
 */
class DocumentReviewOrphanTypeTest extends TestCase
{
    use RefreshDatabase;

    public function test_document_review_renders_when_document_type_is_missing(): void
    {
        $admin = $this->actingAsAdminWithPermissions(['membership.requests.view']);

        $user = User::factory()->create();
        $type = MembershipType::factory()->create();

        $request = MembershipRequest::factory()->create([
            'user_id' => $user->id,
            'membership_type_id' => $type->id,
        ]);

        // Orphaned document: document_type_id points at a type that does not
        // exist, so documentType resolves to null. Reproduce prod's FK-bypassed
        // state (the local schema FK would otherwise block this insert).
        Schema::disableForeignKeyConstraints();
        try {
            $document = $request->documents()->create([
                'document_type_id' => 999999,
                'filepath' => 'uploads/membership_documents/orphan.jpg',
                'original_name' => 'orphan.jpg',
                'mime_type' => 'image/jpeg',
                'filesize' => 1024,
                'status' => 'pending',
            ]);
        } finally {
            Schema::enableForeignKeyConstraints();
        }

        Livewire::actingAs($admin, 'admin')
            ->test(DocumentReview::class, ['document' => $document])
            ->assertOk()
            ->assertSeeText(__('membership.documents.untyped_label'))
            ->assertSeeText('orphan.jpg');
    }

    /**
     * @param  list<string>  $permissions
     */
    private function actingAsAdminWithPermissions(array $permissions): AdminUser
    {
        $admin = AdminUser::factory()->create();

        foreach ($permissions as $permissionName) {
            $permission = Permission::query()->firstOrCreate(
                ['name' => $permissionName],
                [
                    'display_name' => ucfirst(str_replace('.', ' ', $permissionName)),
                    'group' => 'membership',
                ],
            );

            $admin->permissions()->syncWithoutDetaching([$permission->id]);
        }

        session()->start();
        $this->actingAs($admin, 'admin');

        return $admin;
    }
}
