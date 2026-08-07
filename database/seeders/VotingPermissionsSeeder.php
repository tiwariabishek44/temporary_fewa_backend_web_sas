<?php

namespace Database\Seeders;

use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Seeder;

/**
 * Seeds the seven Voting (polls) module permissions for existing tenants.
 *
 * Safe to re-run (idempotent via updateOrCreate / syncWithoutDetaching).
 * Run this after deploying the voting module to add permissions to existing
 * tenant DBs without disrupting other roles. Mirrors LoanPermissionsSeeder.
 */
class VotingPermissionsSeeder extends Seeder
{
    public function run(): void
    {
        $permDefs = [
            ['name' => 'voting.view',         'display_name' => 'View polls',          'group' => 'voting'],
            ['name' => 'voting.create',       'display_name' => 'Create polls',        'group' => 'voting'],
            ['name' => 'voting.update',       'display_name' => 'Update polls',        'group' => 'voting'],
            ['name' => 'voting.publish',      'display_name' => 'Publish polls',       'group' => 'voting'],
            ['name' => 'voting.close',        'display_name' => 'Close polls',         'group' => 'voting'],
            ['name' => 'voting.delete',       'display_name' => 'Delete polls',        'group' => 'voting'],
            ['name' => 'voting.view_results', 'display_name' => 'View poll results',   'group' => 'voting'],
        ];

        foreach ($permDefs as $def) {
            Permission::query()->updateOrCreate(
                ['name' => $def['name']],
                ['display_name' => $def['display_name'], 'group' => $def['group']]
            );
        }

        $allVotingPermIds = Permission::query()
            ->whereIn('name', array_column($permDefs, 'name'))
            ->pluck('id');

        $superadmin = Role::query()->where('name', 'superadmin')->first();
        if ($superadmin !== null) {
            $superadmin->permissions()->syncWithoutDetaching($allVotingPermIds);
        }
    }
}
