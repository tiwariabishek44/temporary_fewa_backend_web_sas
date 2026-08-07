<?php

namespace Tests\Feature\Admin\Membership;

use App\Models\AdminUser;
use App\Models\Permission;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class TypeFormTest extends TestCase
{
    use RefreshDatabase;

    private function actingAdminWithManagePermission(): AdminUser
    {
        $admin = AdminUser::factory()->create();

        $permission = Permission::query()->firstOrCreate(
            ['name' => 'membership.types.manage'],
            [
                'display_name' => 'Manage membership types',
                'group' => 'membership',
            ],
        );

        $admin->permissions()->syncWithoutDetaching([$permission->id]);

        session()->start();

        $this->actingAs($admin, 'admin');

        return $admin;
    }

    public function test_authorized_admin_can_view_create_form(): void
    {
        $this->actingAdminWithManagePermission();

        $response = $this->get(route('admin.membership.types.create'));

        $response
            ->assertOk()
            ->assertSeeText(__('membership.admin.types.add'))
            ->assertSeeText(__('Code (two digits)'));
    }

    public function test_edit_route_returns_404_for_unknown_membership_type(): void
    {
        $this->actingAdminWithManagePermission();

        $response = $this->get(route('admin.membership.types.edit', ['membershipType' => 9999]));

        $response->assertNotFound();
    }
}
