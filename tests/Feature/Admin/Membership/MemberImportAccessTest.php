<?php

namespace Tests\Feature\Admin\Membership;

use App\Models\AdminUser;
use App\Models\Permission;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class MemberImportAccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_authorized_admin_can_view_member_import_page(): void
    {
        $this->actingAsAdminWithPermissions(['membership.members.manage']);

        $response = $this->get('/admin/members/import');

        $response->assertOk();
        $response->assertSee(__('nav.admin.member_import'));
    }

    public function test_admin_without_permission_cannot_view_member_import_page(): void
    {
        $admin = AdminUser::factory()->create();
        session()->start();
        $this->actingAs($admin, 'admin');

        $response = $this->get('/admin/members/import');

        $response->assertForbidden();
    }

    /**
     * @param  list<string>  $permissions
     */
    private function actingAsAdminWithPermissions(array $permissions): void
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
    }
}

