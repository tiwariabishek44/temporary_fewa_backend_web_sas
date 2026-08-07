<?php

namespace Database\Seeders;

use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Seeder;

/**
 * Seeds the four Saving Schemes module permissions for existing tenants.
 *
 * Safe to re-run (idempotent via updateOrCreate / syncWithoutDetaching).
 * Run this after deploying the saving_schemes module to backfill permissions
 * onto existing tenant DBs without disrupting other roles. New tenants get
 * these via RolesAndPermissionsSeeder at provision time.
 */
class SavingSchemesPermissionsSeeder extends Seeder
{
    public function run(): void
    {
        $permDefs = [
            ['name' => 'saving_schemes.view',   'display_name' => 'View saving schemes',   'group' => 'saving_schemes'],
            ['name' => 'saving_schemes.create', 'display_name' => 'Create saving schemes', 'group' => 'saving_schemes'],
            ['name' => 'saving_schemes.update', 'display_name' => 'Update saving schemes', 'group' => 'saving_schemes'],
            ['name' => 'saving_schemes.delete', 'display_name' => 'Delete saving schemes', 'group' => 'saving_schemes'],
        ];

        foreach ($permDefs as $def) {
            Permission::query()->updateOrCreate(
                ['name' => $def['name']],
                ['display_name' => $def['display_name'], 'group' => $def['group']]
            );
        }

        $allSavingPermIds = Permission::query()
            ->whereIn('name', array_column($permDefs, 'name'))
            ->pluck('id');

        $superadmin = Role::query()->where('name', 'superadmin')->first();
        if ($superadmin !== null) {
            $superadmin->permissions()->syncWithoutDetaching($allSavingPermIds);
        }
    }
}
