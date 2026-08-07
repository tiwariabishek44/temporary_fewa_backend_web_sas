<?php

namespace Database\Seeders;

use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Seeder;

/**
 * Seeds the three Availability Networks module permissions for existing tenants.
 *
 * Safe to re-run (idempotent via updateOrCreate / syncWithoutDetaching).
 * Run this after deploying the availability networks module to add permissions
 * to existing tenant DBs without disrupting other roles. Mirrors RemittancePermissionsSeeder.
 */
class AvailabilityPermissionsSeeder extends Seeder
{
    public function run(): void
    {
        $permDefs = [
            ['name' => 'availability.view',     'display_name' => 'View availability networks',    'group' => 'availability'],
            ['name' => 'availability.manage',   'display_name' => 'Manage availability networks',  'group' => 'availability'],
            ['name' => 'availability.moderate', 'display_name' => 'Moderate availability submissions', 'group' => 'availability'],
        ];

        foreach ($permDefs as $def) {
            Permission::query()->updateOrCreate(
                ['name' => $def['name']],
                ['display_name' => $def['display_name'], 'group' => $def['group']]
            );
        }

        $ids = Permission::query()
            ->whereIn('name', array_column($permDefs, 'name'))
            ->pluck('id');

        $superadmin = Role::query()->where('name', 'superadmin')->first();
        if ($superadmin !== null) {
            $superadmin->permissions()->syncWithoutDetaching($ids);
        }
    }
}
