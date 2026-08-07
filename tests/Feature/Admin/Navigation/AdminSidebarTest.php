<?php

namespace Tests\Feature\Admin\Navigation;

use App\Models\AdminUser;
use App\Models\Permission;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class AdminSidebarTest extends TestCase
{
    use RefreshDatabase;

    public function test_sidebar_shows_member_import_for_authorized_admin(): void
    {
        $this->actingAsAdminWithPermissions([
            'admin.dashboard.view',
            'membership.members.manage',
        ]);

        $response = $this->get('/admin');

        $response->assertOk();
        $response->assertSee(__('nav.admin.member_import'));
        $response->assertSee(route('admin.members.import'), false);
    }

    public function test_sidebar_hides_links_without_required_permissions(): void
    {
        $this->actingAsAdminWithPermissions(['admin.dashboard.view']);

        $response = $this->get('/admin');

        $response->assertOk();
        $response->assertDontSee(__('nav.admin.member_import'));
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
                    'group' => explode('.', $permissionName, 2)[0] ?? 'admin',
                ],
            );

            $admin->permissions()->syncWithoutDetaching([$permission->id]);
        }

        session()->start();
        $this->actingAs($admin, 'admin');
    }
}
