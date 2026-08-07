<?php

namespace Tests\Feature\Admin\Media;

use App\Models\AdminUser;
use App\Models\Permission;
use App\Support\Permissions\PermissionHelper;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class AlbumAuthorizationTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_without_media_manage_permission_receives_custom_403(): void
    {
        $admin = AdminUser::factory()->create(['is_active' => true]);

        session()->start();
        $this->actingAs($admin, 'admin');

        $response = $this->get(route('admin.media.albums.create'));

        $response->assertStatus(403);
        $response->assertSeeText(__('errors.403.title'));
        $response->assertSeeText(__('permissions.messages.media.manage'));
    }

    public function test_admin_with_media_manage_permission_can_view_create_form(): void
    {
        $admin = AdminUser::factory()->create(['is_active' => true]);
        $this->attachPermissions($admin, ['media.manage']);
        $this->assertTrue(PermissionHelper::adminCan($admin->fresh(), 'media.manage'));

        session()->start();
        $this->actingAs($admin, 'admin');
        $this->assertSame($admin->id, auth('admin')->id());

        $response = $this->get(route('admin.media.albums.create'));

        $response->assertOk();
        $response->assertSeeText(__('media.admin.albums.create_heading'));
    }

    private function attachPermissions(AdminUser $admin, array $permissions): void
    {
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
    }
}
