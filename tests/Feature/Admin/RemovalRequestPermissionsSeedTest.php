<?php

namespace Tests\Feature\Admin;

use App\Models\Permission;
use App\Models\Role;
use Database\Seeders\RolesAndPermissionsSeeder;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class RemovalRequestPermissionsSeedTest extends TestCase
{
    use RefreshDatabase;

    public function test_seed_creates_removal_request_permissions(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        foreach (['cms.removal-requests.view', 'cms.removal-requests.manage'] as $name) {
            $this->assertNotNull(
                Permission::where('name', $name)->first(),
                "Expected permission {$name} to be seeded."
            );
        }
    }

    public function test_superadmin_and_board_editor_hold_removal_permissions(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        $superadmin = Role::where('name', 'superadmin')->first();
        $boardEditor = Role::where('name', 'board_editor')->first();

        foreach (['cms.removal-requests.view', 'cms.removal-requests.manage'] as $name) {
            $this->assertTrue(
                $superadmin->permissions()->where('name', $name)->exists(),
                "superadmin should hold {$name}"
            );
            $this->assertTrue(
                $boardEditor->permissions()->where('name', $name)->exists(),
                "board_editor should hold {$name}"
            );
        }
    }
}
