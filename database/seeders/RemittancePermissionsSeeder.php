<?php

namespace Database\Seeders;

use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Seeder;

/**
 * Seeds the three Remittance module permissions for existing tenants.
 *
 * Safe to re-run (idempotent via updateOrCreate / syncWithoutDetaching).
 * Run this after deploying the remittance module to add permissions to existing
 * tenant DBs without disrupting other roles. Mirrors ServicesPermissionsSeeder.
 */
class RemittancePermissionsSeeder extends Seeder
{
    public function run(): void
    {
        $permDefs = [
            ['name' => 'remittance.view',          'display_name' => 'View remittance',          'group' => 'remittance'],
            ['name' => 'remittance.manage',        'display_name' => 'Manage remittance',        'group' => 'remittance'],
            ['name' => 'remittance.fields.manage', 'display_name' => 'Manage remittance fields', 'group' => 'remittance'],
        ];

        foreach ($permDefs as $def) {
            Permission::query()->updateOrCreate(
                ['name' => $def['name']],
                ['display_name' => $def['display_name'], 'group' => $def['group']]
            );
        }

        $allRemittancePermIds = Permission::query()
            ->whereIn('name', array_column($permDefs, 'name'))
            ->pluck('id');

        $superadmin = Role::query()->where('name', 'superadmin')->first();
        if ($superadmin !== null) {
            $superadmin->permissions()->syncWithoutDetaching($allRemittancePermIds);
        }
    }
}
