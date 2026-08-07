<?php

namespace Tests\Feature\Admin\Voting;

use App\Models\Permission;
use App\Models\Role;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\VotingPermissionsSeeder;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class PermissionsSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_seeds_seven_voting_permissions(): void
    {
        $this->seed(VotingPermissionsSeeder::class);

        foreach ([
            'voting.view', 'voting.create', 'voting.update', 'voting.publish',
            'voting.close', 'voting.delete', 'voting.view_results',
        ] as $perm) {
            $this->assertNotNull(Permission::where('name', $perm)->first(), "Missing: $perm");
        }
    }

    public function test_attaches_voting_permissions_to_superadmin_role(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->seed(VotingPermissionsSeeder::class);

        $superadmin = Role::query()->where('name', 'superadmin')->firstOrFail();
        $names = $superadmin->permissions()->pluck('name');

        $this->assertTrue($names->contains('voting.view'));
        $this->assertTrue($names->contains('voting.view_results'));
    }

    public function test_is_idempotent(): void
    {
        $this->seed(VotingPermissionsSeeder::class);
        $this->seed(VotingPermissionsSeeder::class);

        $this->assertSame(1, Permission::query()->where('name', 'voting.view')->count());
    }
}
