<?php

namespace Database\Seeders;

use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Seeder;

/**
 * Seeds the two Sub-Organizations module permissions for existing tenants.
 *
 * Safe to re-run (idempotent via updateOrCreate / syncWithoutDetaching).
 * Run this after deploying the suborgs module to add permissions to existing
 * tenant DBs without disrupting other roles. Mirrors RemittancePermissionsSeeder.
 */
class SubOrgsPermissionsSeeder extends Seeder
{
    public function run(): void
    {
        $permDefs = [
            ['name' => 'suborgs.view',   'display_name' => 'View sub-organizations',                                            'group' => 'suborgs'],
            ['name' => 'suborgs.manage', 'display_name' => 'Create, edit, suspend sub-organizations and appoint their admins', 'group' => 'suborgs'],
        ];

        foreach ($permDefs as $def) {
            Permission::query()->updateOrCreate(
                ['name' => $def['name']],
                ['display_name' => $def['display_name'], 'group' => $def['group']]
            );
        }

        $allSuborgsPermIds = Permission::query()
            ->whereIn('name', array_column($permDefs, 'name'))
            ->pluck('id');

        $superadmin = Role::query()->where('name', 'superadmin')->first();
        if ($superadmin !== null) {
            $superadmin->permissions()->syncWithoutDetaching($allSuborgsPermIds);
        }
    }
}
