<?php

namespace Database\Seeders;

use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Seeder;

/**
 * Seeds the four Services module permissions for existing tenants.
 *
 * Safe to re-run (idempotent via updateOrCreate / syncWithoutDetaching).
 * Run this after deploying the services module to add permissions to existing
 * tenant DBs without disrupting other roles. Mirrors VotingPermissionsSeeder.
 */
class ServicesPermissionsSeeder extends Seeder
{
    public function run(): void
    {
        $permDefs = [
            ['name' => 'services.view',              'display_name' => 'View services',            'group' => 'services'],
            ['name' => 'services.manage',            'display_name' => 'Manage services',          'group' => 'services'],
            ['name' => 'services.categories.manage', 'display_name' => 'Manage service categories', 'group' => 'services'],
            ['name' => 'services.fields.manage',     'display_name' => 'Manage service fields',    'group' => 'services'],
        ];

        foreach ($permDefs as $def) {
            Permission::query()->updateOrCreate(
                ['name' => $def['name']],
                ['display_name' => $def['display_name'], 'group' => $def['group']]
            );
        }

        $allServicesPermIds = Permission::query()
            ->whereIn('name', array_column($permDefs, 'name'))
            ->pluck('id');

        $superadmin = Role::query()->where('name', 'superadmin')->first();
        if ($superadmin !== null) {
            $superadmin->permissions()->syncWithoutDetaching($allServicesPermIds);
        }
    }
}
