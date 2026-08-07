<?php

namespace Tests\Feature\MemberTypes;

use App\Models\Permission;
use App\Models\Role;
use Database\Seeders\MemberTypePermissionsSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class MemberTypePermissionsTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @var list<string>
     */
    private array $perms = [
        'member_types.view',
        'member_types.manage_entries',
        'member_types.publish',
    ];

    public function test_seeds_three_member_type_permissions(): void
    {
        $this->seed(MemberTypePermissionsSeeder::class);

        foreach ($this->perms as $perm) {
            $this->assertTrue(
                Permission::where('name', $perm)->exists(),
                "Expected permission {$perm} to exist after seeding."
            );
        }
    }

    public function test_superadmin_role_receives_all_three_permissions(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->seed(MemberTypePermissionsSeeder::class);

        $superadmin = Role::query()->where('name', 'superadmin')->firstOrFail();

        foreach ($this->perms as $perm) {
            $this->assertTrue(
                $superadmin->permissions()->where('name', $perm)->exists(),
                "superadmin should hold {$perm}"
            );
        }
    }

    public function test_board_editor_role_receives_all_three_permissions(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->seed(MemberTypePermissionsSeeder::class);

        $boardEditor = Role::query()->where('name', 'board_editor')->firstOrFail();

        foreach ($this->perms as $perm) {
            $this->assertTrue(
                $boardEditor->permissions()->where('name', $perm)->exists(),
                "board_editor should hold {$perm}"
            );
        }
    }

    public function test_seeder_is_idempotent(): void
    {
        $this->seed(MemberTypePermissionsSeeder::class);
        $this->seed(MemberTypePermissionsSeeder::class);

        foreach ($this->perms as $perm) {
            $this->assertSame(
                1,
                Permission::query()->where('name', $perm)->count(),
                "Permission {$perm} should exist exactly once after double seed."
            );
        }
    }
}
