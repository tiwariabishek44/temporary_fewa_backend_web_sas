<?php

namespace Tests\Feature\Admin\Cms;

use App\Livewire\Admin\Cms\AboutPageEditor;
use App\Livewire\Admin\Cms\ContactPageEditor;
use App\Livewire\Admin\Cms\HomePageEditor;
use App\Models\AboutPage;
use App\Models\AdminUser;
use App\Models\ContactPage;
use App\Models\HomePage;
use App\Models\Permission;
use Livewire\Livewire;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * Regression for the prod 500 on /admin/cms/pages where tenants provisioned
 * without StaticPagesSeeder (the default seed list omits it) had no singleton
 * row, causing a TypeError on the non-nullable typed `$page` property at
 * mount time. Each editor must now self-bootstrap its singleton row.
 *
 * NOTE: the Privacy/Terms CMS editors were removed when legal docs moved to the
 * superadmin-owned /legal/* surface (tenant_legal_documents). Their self-
 * bootstrap coverage was deleted with them; the privacy_policy_pages /
 * terms_pages tables + models are kept only for the mobile API.
 */
class SingletonPageEditorBootstrapTest extends TestCase
{
    use RefreshDatabase;

    public function test_home_page_editor_self_bootstraps_when_no_row_exists(): void
    {
        $this->actingAsAdminWithPermissions(['cms.home.manage']);
        $this->assertSame(0, HomePage::query()->count());

        Livewire::test(HomePageEditor::class)->assertOk();

        $this->assertSame(1, HomePage::query()->count());
    }

    public function test_about_page_editor_self_bootstraps_when_no_row_exists(): void
    {
        $this->actingAsAdminWithPermissions(['cms.about.manage']);
        $this->assertSame(0, AboutPage::query()->count());

        Livewire::test(AboutPageEditor::class)->assertOk();

        $this->assertSame(1, AboutPage::query()->count());
    }

    public function test_contact_page_editor_self_bootstraps_when_no_row_exists(): void
    {
        $this->actingAsAdminWithPermissions(['cms.contact.manage']);
        $this->assertSame(0, ContactPage::query()->count());

        Livewire::test(ContactPageEditor::class)->assertOk();

        $this->assertSame(1, ContactPage::query()->count());
    }

    public function test_editors_do_not_create_a_second_row_when_one_exists(): void
    {
        $this->actingAsAdminWithPermissions([
            'cms.home.manage',
            'cms.about.manage',
            'cms.contact.manage',
        ]);

        $home = HomePage::factory()->create();
        $about = AboutPage::query()->create([
            'banner_title_en' => 'Existing About',
            'story_title_en' => 'Story',
            'story_body_en' => '',
            'banner_image_path' => 'placeholder.png',
            'story_image_path' => 'placeholder.png',
            'is_published' => true,
        ]);
        $contact = ContactPage::query()->create([
            'banner_title_en' => 'Existing Contact',
            'banner_image_path' => 'placeholder.png',
            'is_published' => true,
        ]);

        Livewire::test(HomePageEditor::class)->assertOk();
        Livewire::test(AboutPageEditor::class)->assertOk();
        Livewire::test(ContactPageEditor::class)->assertOk();

        $this->assertSame(1, HomePage::query()->count());
        $this->assertSame(1, AboutPage::query()->count());
        $this->assertSame(1, ContactPage::query()->count());

        $this->assertSame($home->id, HomePage::query()->first()->id);
        $this->assertSame($about->id, AboutPage::query()->first()->id);
        $this->assertSame($contact->id, ContactPage::query()->first()->id);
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
                    'group' => 'content',
                ],
            );

            $admin->permissions()->syncWithoutDetaching([$permission->id]);
        }

        session()->start();
        $this->actingAs($admin, 'admin');

        return $admin;
    }
}
