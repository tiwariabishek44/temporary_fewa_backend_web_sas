<?php

namespace Tests\Feature\Admin\Announcements;

use App\Livewire\Admin\Announcements\AnnouncementBannerManager;
use App\Models\AdminUser;
use App\Models\AnnouncementBanner;
use App\Models\Permission;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class AnnouncementBannerManagerTest extends TestCase
{
    use RefreshDatabase;

    // ── Authorization ─────────────────────────────────────────────────

    public function test_mount_aborts_403_without_view_permission(): void
    {
        $admin = AdminUser::factory()->create();
        session()->start();
        $this->actingAs($admin, 'admin');

        $component = new AnnouncementBannerManager;

        try {
            $component->mount();
            $this->fail('Expected 403.');
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }
    }

    public function test_manage_actions_abort_403_without_manage_permission(): void
    {
        $this->actingAsAdminWithPermissions(['announcement_banner.view']);

        $banner = AnnouncementBanner::factory()->create();

        $component = new AnnouncementBannerManager;
        $component->mount();

        try {
            $component->openCreate();
            $this->fail('Expected 403 on openCreate.');
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }

        try {
            $component->toggleActive($banner->id);
            $this->fail('Expected 403 on toggleActive.');
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }
    }

    // ── Create ────────────────────────────────────────────────────────

    public function test_create_requires_title(): void
    {
        $this->actingAsAdminWithPermissions(['announcement_banner.view', 'announcement_banner.manage']);

        Livewire::test(AnnouncementBannerManager::class)
            ->call('openCreate')
            ->set('title', '')
            ->call('save')
            ->assertHasErrors(['title']);
    }

    public function test_create_requires_at_least_image_or_pdf(): void
    {
        Storage::fake('public');
        $this->actingAsAdminWithPermissions(['announcement_banner.view', 'announcement_banner.manage']);

        Livewire::test(AnnouncementBannerManager::class)
            ->call('openCreate')
            ->set('title', 'Test Banner')
            ->call('save')
            ->assertHasErrors(['imageUpload']);
    }

    public function test_create_with_image_persists_correctly(): void
    {
        Storage::fake('public');
        $admin = $this->actingAsAdminWithPermissions(['announcement_banner.view', 'announcement_banner.manage']);

        $image = UploadedFile::fake()->image('banner.jpg', 800, 600);

        Livewire::test(AnnouncementBannerManager::class)
            ->call('openCreate')
            ->set('title', 'Grand Opening')
            ->set('linkUrl', 'https://example.com')
            ->set('displayOrder', 5)
            ->set('isActive', true)
            ->set('imageUpload', $image)
            ->call('save')
            ->assertHasNoErrors()
            ->assertSet('showForm', false);

        $banner = AnnouncementBanner::query()->first();
        $this->assertNotNull($banner);
        $this->assertSame('Grand Opening', $banner->title);
        $this->assertSame('https://example.com', $banner->link_url);
        $this->assertSame(5, $banner->display_order);
        $this->assertTrue($banner->is_active);
        $this->assertNotNull($banner->image_file_id);
        $this->assertSame($admin->id, $banner->created_by);
    }

    // ── Edit ──────────────────────────────────────────────────────────

    public function test_edit_loads_existing_values(): void
    {
        $this->actingAsAdminWithPermissions(['announcement_banner.view', 'announcement_banner.manage']);

        $banner = AnnouncementBanner::factory()->create([
            'title' => 'Existing Banner',
            'display_order' => 3,
            'is_active' => false,
        ]);

        Livewire::test(AnnouncementBannerManager::class)
            ->call('openEdit', $banner->id)
            ->assertSet('title', 'Existing Banner')
            ->assertSet('displayOrder', 3)
            ->assertSet('isActive', false)
            ->assertSet('showForm', true);
    }

    public function test_edit_updates_existing_banner(): void
    {
        Storage::fake('public');
        $admin = $this->actingAsAdminWithPermissions(['announcement_banner.view', 'announcement_banner.manage']);

        $banner = AnnouncementBanner::factory()->create(['title' => 'Old Title', 'display_order' => 1]);

        Livewire::test(AnnouncementBannerManager::class)
            ->call('openEdit', $banner->id)
            ->set('title', 'Updated Title')
            ->set('displayOrder', 10)
            ->call('save')
            ->assertHasNoErrors();

        $banner->refresh();
        $this->assertSame('Updated Title', $banner->title);
        $this->assertSame(10, $banner->display_order);
        $this->assertSame($admin->id, $banner->updated_by);
    }

    // ── Toggle + Delete ───────────────────────────────────────────────

    public function test_toggle_active_flips_is_active(): void
    {
        $this->actingAsAdminWithPermissions(['announcement_banner.view', 'announcement_banner.manage']);

        $banner = AnnouncementBanner::factory()->create(['is_active' => true]);

        Livewire::test(AnnouncementBannerManager::class)
            ->call('toggleActive', $banner->id);

        $this->assertFalse($banner->refresh()->is_active);

        Livewire::test(AnnouncementBannerManager::class)
            ->call('toggleActive', $banner->id);

        $this->assertTrue($banner->refresh()->is_active);
    }

    public function test_delete_removes_banner_and_files(): void
    {
        Storage::fake('public');
        $this->actingAsAdminWithPermissions(['announcement_banner.view', 'announcement_banner.manage']);

        // Create a file + banner referencing it
        Storage::disk('public')->put('announcements/img.jpg', 'fake');
        $file = \App\Models\File::query()->create([
            'disk' => 'public',
            'path' => 'announcements/img.jpg',
            'original_name' => 'img.jpg',
            'mime_type' => 'image/jpeg',
            'size' => 4,
            'scope' => 'public',
            'collection' => 'announcement-banners',
        ]);
        $banner = AnnouncementBanner::factory()->create(['image_file_id' => $file->id]);

        Livewire::test(AnnouncementBannerManager::class)
            ->call('delete', $banner->id);

        $this->assertDatabaseMissing('announcement_banners', ['id' => $banner->id]);
        $this->assertDatabaseMissing('files', ['id' => $file->id]);
        Storage::disk('public')->assertMissing('announcements/img.jpg');
    }

    // ── Search / filter ───────────────────────────────────────────────

    public function test_search_filters_by_title(): void
    {
        $this->actingAsAdminWithPermissions(['announcement_banner.view']);

        AnnouncementBanner::factory()->create(['title' => 'Annual Report']);
        AnnouncementBanner::factory()->create(['title' => 'Meeting Notice']);

        Livewire::test(AnnouncementBannerManager::class)
            ->set('search', 'Annual')
            ->assertViewHas('banners', fn ($banners) => $banners->count() === 1);
    }

    public function test_status_filter_active_shows_only_active(): void
    {
        $this->actingAsAdminWithPermissions(['announcement_banner.view']);

        AnnouncementBanner::factory()->create(['is_active' => true]);
        AnnouncementBanner::factory()->create(['is_active' => false]);

        Livewire::test(AnnouncementBannerManager::class)
            ->set('statusFilter', 'active')
            ->assertViewHas('banners', fn ($banners) => $banners->count() === 1);
    }

    // ── Helpers ───────────────────────────────────────────────────────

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
                    'display_name' => ucfirst(str_replace(['.', '_'], ' ', $permissionName)),
                    'group' => 'content',
                ]
            );

            $admin->permissions()->syncWithoutDetaching([$permission->id]);
        }

        session()->start();

        return tap($admin, fn (AdminUser $user) => $this->actingAs($user, 'admin'));
    }
}
