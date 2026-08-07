<?php

namespace Tests\Feature\Database;

use App\Models\Permission;
use App\Models\Role;
use Database\Seeders\RolesAndPermissionsSeeder;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class RolesAndPermissionsSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_roles_and_permissions_seed_successfully(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        $this->assertGreaterThan(0, Permission::query()->count());

        $superadmin = Role::query()->where('name', 'superadmin')->firstOrFail();
        $membershipOfficer = Role::query()->where('name', 'membership_officer')->firstOrFail();

        $this->assertSame(
            Permission::query()->count(),
            $superadmin->permissions()->count()
        );

        $this->assertTrue(
            $membershipOfficer->permissions()->where('name', 'membership.requests.review')->exists()
        );

        $this->assertFalse(
            $membershipOfficer->permissions()->where('name', 'settings.manage')->exists()
        );
    }
}
