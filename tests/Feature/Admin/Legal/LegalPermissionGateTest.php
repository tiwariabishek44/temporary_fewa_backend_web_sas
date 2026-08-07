<?php

namespace Tests\Feature\Admin\Legal;

use App\Livewire\Admin\Legal\LegalCategoryForm;
use App\Livewire\Admin\Legal\LegalCategoryTable;
use App\Livewire\Admin\Legal\LegalDocumentForm;
use App\Livewire\Admin\Legal\LegalDocumentTable;
use App\Livewire\Admin\Legal\LegalPage;
use App\Models\AdminUser;
use App\Models\LegalCategory;
use App\Models\LegalDocument;
use App\Models\Permission;
use Livewire\Livewire;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * Fix B regression: the Legal Livewire components must gate on the SAME
 * permission namespace that the routes (routes/tenant-web.php) and the
 * RolesAndPermissionsSeeder use — and the permissions must form a coherent
 * READ-ONLY vs MUTATE vs PUBLISH ladder matching the route middleware:
 *
 *   legal.view    → open /admin/legal and browse documents + categories
 *                   read-only (LegalPage + both embedded tables mount on this;
 *                   admin.legal.index route is gated on legal.view). NO 403,
 *                   NO mutation buttons.
 *   legal.manage  → create/edit/delete documents + categories (the create/edit
 *                   routes + the forms + the destructive table actions).
 *   legal.publish → publish a document (savePublished only).
 *
 * The never-seeded `cms.legal.*` namespace was the original bug; uniformly
 * collapsing everything onto `legal.manage` was the second bug — a delegated
 * read-only admin (legal.view) saw the sidebar link, passed the route
 * middleware, then 403'd from the components / embedded tables.
 *
 * The tenant `superadmin` role bypasses all checks (AdminUser::hasPermission
 * short-circuits true), so the primary admin was never blocked.
 *
 * These tests use a NON-superadmin AdminUser with explicit `legal.*` perms.
 */
class LegalPermissionGateTest extends TestCase
{
    use RefreshDatabase;

    /**
     * A delegated (non-superadmin) admin holding the seeded `legal.*` perms
     * must be able to open the legal index, the document form and the
     * category form WITHOUT a 403.
     */
    public function test_delegated_role_with_legal_perms_can_load_legal_screens(): void
    {
        $this->actingAsAdminWithPermissions(['legal.view', 'legal.manage']);

        Livewire::test(LegalPage::class)
            ->assertOk()
            ->assertSet('tab', 'documents');

        Livewire::test(LegalDocumentTable::class)->assertOk();
        Livewire::test(LegalCategoryTable::class)->assertOk();
        Livewire::test(LegalDocumentForm::class)->assertOk();
        Livewire::test(LegalCategoryForm::class)->assertOk();
    }

    /**
     * READ-ONLY: an admin holding ONLY `legal.view` must be able to open the
     * legal page and browse both tables with NO 403 — and must NOT see any
     * create / edit / delete affordances. The create/edit FORMS (mutations)
     * remain gated by legal.manage, so a view-only admin is 403'd there.
     */
    public function test_view_only_admin_can_browse_read_only_without_mutation_buttons(): void
    {
        $this->actingAsAdminWithPermissions(['legal.view']);

        // Page + both embedded list tables load read-only (no 403).
        Livewire::test(LegalPage::class)
            ->assertOk()
            ->assertSet('tab', 'documents');
        Livewire::test(LegalDocumentTable::class)->assertOk();
        Livewire::test(LegalCategoryTable::class)->assertOk();

        // The legal-page itself must not render the create buttons.
        $pageHtml = Livewire::test(LegalPage::class)->html();
        $this->assertStringNotContainsString(__('legal.admin.actions.create_document'), $pageHtml, 'View-only admin must not see the create-document button.');
        $this->assertStringNotContainsString(__('legal.admin.actions.create_category'), $pageHtml, 'View-only admin must not see the create-category button.');

        // Seed a document + category so the tables have rows whose action
        // buttons we can assert are absent.
        $category = LegalCategory::query()->create([
            'name_en' => 'Policies', 'name_ne' => 'नीतिहरू', 'slug' => 'ro-policies', 'sort_order' => 0, 'is_active' => true,
        ]);
        $document = LegalDocument::query()->create([
            'legal_category_id' => $category->id, 'title_en' => 'Privacy', 'title_ne' => 'गोपनीयता', 'slug' => 'ro-privacy', 'status' => 'draft',
        ]);

        $docHtml = Livewire::test(LegalDocumentTable::class)->html();
        $this->assertStringNotContainsString(route('admin.legal.documents.edit', $document), $docHtml, 'View-only admin must not see the edit-document link.');
        $this->assertStringNotContainsString('wire:click="delete(', $docHtml, 'View-only admin must not see the delete-document button.');

        $catHtml = Livewire::test(LegalCategoryTable::class)->html();
        $this->assertStringNotContainsString(route('admin.legal.categories.edit', $category), $catHtml, 'View-only admin must not see the edit-category link.');
        $this->assertStringNotContainsString('wire:click="delete(', $catHtml, 'View-only admin must not see the delete-category button.');

        // The create/edit forms are mutations → still gated by legal.manage.
        $this->assertMountAborts403(LegalDocumentForm::class);
        $this->assertMountAborts403(LegalCategoryForm::class);
    }

    /**
     * A view-only admin must be blocked server-side from the destructive table
     * actions even if they forge the Livewire call (button hidden ≠ enforced).
     */
    public function test_view_only_admin_cannot_invoke_destructive_table_actions(): void
    {
        $this->actingAsAdminWithPermissions(['legal.view']);

        $category = LegalCategory::query()->create([
            'name_en' => 'Policies', 'name_ne' => 'नीतिहरू', 'slug' => 'ro-del-cat', 'sort_order' => 0, 'is_active' => true,
        ]);
        $document = LegalDocument::query()->create([
            'legal_category_id' => $category->id, 'title_en' => 'Doc', 'title_ne' => 'कागजात', 'slug' => 'ro-del-doc', 'status' => 'draft',
        ]);

        Livewire::test(LegalDocumentTable::class)
            ->call('delete', $document->id)
            ->assertStatus(403);
        $this->assertDatabaseHas('legal_documents', ['id' => $document->id]);

        Livewire::test(LegalCategoryTable::class)
            ->call('delete', $category->id)
            ->assertStatus(403);
        $this->assertDatabaseHas('legal_categories', ['id' => $category->id]);
    }

    /**
     * MUTATE: a `legal.manage` admin sees the create buttons / row actions and
     * can actually delete a row.
     */
    public function test_manage_admin_sees_and_can_use_mutation_actions(): void
    {
        $this->actingAsAdminWithPermissions(['legal.view', 'legal.manage']);

        // Create buttons present on the page.
        $pageHtml = Livewire::test(LegalPage::class)->html();
        $this->assertStringContainsString(__('legal.admin.actions.create_document'), $pageHtml, 'Manage admin must see the create-document button.');

        $category = LegalCategory::query()->create([
            'name_en' => 'Policies', 'name_ne' => 'नीतिहरू', 'slug' => 'mng-cat', 'sort_order' => 0, 'is_active' => true,
        ]);
        $document = LegalDocument::query()->create([
            'legal_category_id' => $category->id, 'title_en' => 'Doc', 'title_ne' => 'कागजात', 'slug' => 'mng-doc', 'status' => 'draft',
        ]);

        // Row action buttons are rendered for a manage admin.
        $docHtml = Livewire::test(LegalDocumentTable::class)->html();
        $this->assertStringContainsString('wire:click="delete(', $docHtml, 'Manage admin must see the delete-document button.');

        // And the destructive action actually works.
        Livewire::test(LegalDocumentTable::class)
            ->call('delete', $document->id)
            ->assertOk();
        $this->assertDatabaseMissing('legal_documents', ['id' => $document->id]);

        Livewire::test(LegalCategoryTable::class)
            ->call('delete', $category->id)
            ->assertOk();
        $this->assertDatabaseMissing('legal_categories', ['id' => $category->id]);
    }

    /**
     * An admin WITHOUT any legal perms must still be blocked (403) on every
     * legal component — the gate must remain real, just under the right name.
     */
    public function test_admin_without_legal_perms_is_blocked(): void
    {
        // An admin with an unrelated permission only — definitely not superadmin.
        $this->actingAsAdminWithPermissions(['membership.members.manage']);

        $this->assertMountAborts403(LegalPage::class);
        $this->assertMountAborts403(LegalDocumentTable::class);
        $this->assertMountAborts403(LegalCategoryTable::class);
        $this->assertMountAborts403(LegalDocumentForm::class);
        $this->assertMountAborts403(LegalCategoryForm::class);
    }

    /**
     * `legal.publish` correctly gates the publish action: an admin with manage
     * but NOT publish can saveDraft but is 403'd on savePublished.
     */
    public function test_publish_action_requires_legal_publish_permission(): void
    {
        $this->actingAsAdminWithPermissions(['legal.view', 'legal.manage']);

        $category = LegalCategory::query()->create([
            'name_en' => 'Policies',
            'name_ne' => 'नीतिहरू',
            'slug' => 'policies',
            'sort_order' => 0,
            'is_active' => true,
        ]);

        $form = Livewire::test(LegalDocumentForm::class)
            ->set('legalCategoryId', $category->id)
            ->set('titleEn', 'Privacy Policy')
            ->set('titleNe', 'गोपनीयता नीति')
            ->set('slug', 'privacy-policy');

        // saveDraft is allowed under legal.manage.
        $form->call('saveDraft')->assertOk();

        // savePublished must abort 403 without legal.publish.
        $form->call('savePublished')->assertStatus(403);
    }

    /**
     * With `legal.publish` granted, savePublished succeeds.
     */
    public function test_publish_action_allowed_with_legal_publish_permission(): void
    {
        $this->actingAsAdminWithPermissions(['legal.view', 'legal.manage', 'legal.publish']);

        $category = LegalCategory::query()->create([
            'name_en' => 'Policies',
            'name_ne' => 'नीतिहरू',
            'slug' => 'policies-2',
            'sort_order' => 0,
            'is_active' => true,
        ]);

        Livewire::test(LegalDocumentForm::class)
            ->set('legalCategoryId', $category->id)
            ->set('titleEn', 'Terms')
            ->set('titleNe', 'सर्तहरू')
            ->set('slug', 'terms')
            ->call('savePublished')
            ->assertOk();
    }

    private function assertMountAborts403(string $component): void
    {
        // Livewire::test() catches the mount-time abort() and surfaces it as a
        // 403 response on the testable rather than re-throwing, so assert on the
        // response status. (A handful of components also throw directly when the
        // abort happens before the response is built — handle both.)
        try {
            Livewire::test($component)->assertForbidden();
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode(), "{$component} should 403 for an admin without legal perms.");
        }
    }

    private function actingAsAdminWithPermissions(array $permissions): AdminUser
    {
        $admin = AdminUser::factory()->create();

        foreach ($permissions as $permissionName) {
            $permission = Permission::query()->firstOrCreate(
                ['name' => $permissionName],
                [
                    'display_name' => ucfirst(str_replace(['.', '_'], ' ', $permissionName)),
                    'group' => 'legal',
                ],
            );

            $admin->permissions()->syncWithoutDetaching([$permission->id]);
        }

        session()->start();
        $this->actingAs($admin, 'admin');

        return $admin;
    }
}
