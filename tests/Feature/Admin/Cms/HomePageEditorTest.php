<?php

namespace Tests\Feature\Admin\Cms;

use App\Livewire\Admin\Cms\HomePageEditor;
use App\Models\AdminUser;
use App\Models\HomePage;
use App\Models\HomePageBanner;
use App\Models\Permission;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class HomePageEditorTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_update_mobile_app_section_with_image(): void
    {
        $this->actingAsAdminWithPermissions(['cms.home.manage']);

        $page = HomePage::factory()->create([
            'mobile_app_image_path' => null,
        ]);

        Storage::fake('public');

        Livewire::test(HomePageEditor::class)
            ->set('form.mobile_app_title_en', 'Fewa OMS App')
            ->set('form.mobile_app_cta_url', 'https://example.com/app')
            ->set('mobileAppImageUpload', UploadedFile::fake()->image('app.jpg', 600, 600))
            ->call('saveSection', 'mobile_app')
            ->assertHasNoErrors();

        $page->refresh();

        $this->assertSame('Fewa OMS App', $page->mobile_app_title_en);
        $this->assertSame('https://example.com/app', $page->mobile_app_cta_url);
        $this->assertNotNull($page->mobile_app_image_path);
        Storage::disk('public')->assertExists($page->mobile_app_image_path);
    }

    public function test_admin_can_save_store_links_and_second_screenshot(): void
    {
        $this->actingAsAdminWithPermissions(['cms.home.manage']);

        $page = HomePage::factory()->create([
            'mobile_app_image_path' => 'static-pages/home/mobile-app/existing.jpg',
        ]);

        Storage::fake('public');

        Livewire::test(HomePageEditor::class)
            ->set('form.mobile_app_title_en', 'Fewa OMS App')
            ->set('form.mobile_app_ios_url', 'https://apps.apple.com/app/example')
            ->set('form.mobile_app_android_url', 'https://play.google.com/store/apps/details?id=example')
            ->set('form.mobile_app_apk_url', 'https://example.com/app.apk')
            ->set('form.mobile_app_image_2_alt_en', 'Second screenshot')
            ->set('mobileAppImage2Upload', UploadedFile::fake()->image('app-2.jpg', 600, 600))
            ->call('saveSection', 'mobile_app')
            ->assertHasNoErrors();

        $page->refresh();

        $this->assertSame('https://apps.apple.com/app/example', $page->mobile_app_ios_url);
        $this->assertSame('https://play.google.com/store/apps/details?id=example', $page->mobile_app_android_url);
        $this->assertSame('https://example.com/app.apk', $page->mobile_app_apk_url);
        $this->assertSame('Second screenshot', $page->mobile_app_image_2_alt_en);
        $this->assertNotNull($page->mobile_app_image_2_path);
        Storage::disk('public')->assertExists($page->mobile_app_image_2_path);
    }

    public function test_invalid_store_link_is_rejected(): void
    {
        $this->actingAsAdminWithPermissions(['cms.home.manage']);

        HomePage::factory()->create([
            'mobile_app_image_path' => 'static-pages/home/mobile-app/existing.jpg',
        ]);

        Livewire::test(HomePageEditor::class)
            ->set('form.mobile_app_ios_url', 'not-a-valid-url')
            ->call('saveSection', 'mobile_app')
            ->assertHasErrors(['form.mobile_app_ios_url']);
    }

    public function test_mobile_app_image_is_required_when_section_enabled_without_existing_asset(): void
    {
        $this->actingAsAdminWithPermissions(['cms.home.manage']);

        HomePage::factory()->create([
            'mobile_app_is_active' => true,
            'mobile_app_image_path' => null,
        ]);

        Livewire::test(HomePageEditor::class)
            ->set('form.mobile_app_title_en', 'New App')
            ->call('saveSection', 'mobile_app')
            ->assertHasErrors(['mobileAppImageUpload']);
    }

    public function test_updating_who_section_does_not_require_banners(): void
    {
        $this->actingAsAdminWithPermissions(['cms.home.manage']);

        $page = HomePage::factory()->create([
            'who_title_en' => 'Original title',
        ]);

        HomePageBanner::factory()->for($page, 'homePage')->create([
            'title_en' => 'Existing Banner',
            'image_path' => 'static-pages/home/banners/banner.jpg',
        ]);

        Livewire::test(HomePageEditor::class)
            ->set('form.who_title_en', 'Updated Who We Are')
            ->call('saveSection', 'who')
            ->assertHasNoErrors();

        $page->refresh();

        $this->assertSame('Updated Who We Are', $page->who_title_en);
        $this->assertDatabaseHas('home_page_banners', [
            'home_page_id' => $page->id,
            'title_en' => 'Existing Banner',
        ]);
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
