<?php

namespace Tests\Unit\Support;

use App\Models\AdminUser;
use App\Models\Permission;
use App\Models\Role;
use App\Support\Permissions\PermissionHelper;
use Database\Seeders\RolesAndPermissionsSeeder;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class PermissionHelperTest extends TestCase
{
    use RefreshDatabase;

    public function test_superadmin_role_has_access(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        $admin = AdminUser::factory()->create(['is_active' => true]);

        $superadminRole = Role::query()->where('name', 'superadmin')->firstOrFail();
        $admin->roles()->attach($superadminRole);

        $this->assertTrue(PermissionHelper::adminCan($admin, 'any.permission'));
    }

    public function test_inactive_admin_is_denied(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        $admin = AdminUser::factory()->create(['is_active' => false]);

        $superadminRole = Role::query()->where('name', 'superadmin')->firstOrFail();
        $admin->roles()->attach($superadminRole);

        $this->assertFalse(PermissionHelper::adminCan($admin, 'membership.requests.review'));
    }

    public function test_direct_permission_grants_access(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        $admin = AdminUser::factory()->create(['is_active' => true]);
        $permission = Permission::query()->where('name', 'settings.manage')->firstOrFail();

        $admin->permissions()->attach($permission);

        $this->assertTrue(PermissionHelper::adminCan($admin, 'settings.manage'));
        $this->assertFalse(PermissionHelper::adminCan($admin, 'membership.requests.review'));
    }
}
