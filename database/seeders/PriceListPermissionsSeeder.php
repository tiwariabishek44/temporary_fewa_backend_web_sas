<?php

namespace Database\Seeders;

use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Seeder;

/**
 * Seeds the three Price List module permissions for existing tenants.
 *
 * Safe to re-run (idempotent via updateOrCreate / syncWithoutDetaching).
 * Run this after deploying the price_list module to backfill permissions
 * onto existing tenant DBs without disrupting other roles. New tenants get
 * these via RolesAndPermissionsSeeder at provision time.
 */
class PriceListPermissionsSeeder extends Seeder
{
    public function run(): void
    {
        $permDefs = [
            ['name' => 'price_list.view',              'display_name' => 'View price list',              'group' => 'price_list'],
            ['name' => 'price_list.manage',            'display_name' => 'Manage price list items',      'group' => 'price_list'],
            ['name' => 'price_list.categories.manage', 'display_name' => 'Manage price list categories', 'group' => 'price_list'],
        ];

        foreach ($permDefs as $def) {
            Permission::query()->updateOrCreate(
                ['name' => $def['name']],
                ['display_name' => $def['display_name'], 'group' => $def['group']]
            );
        }

        $allPriceListPermIds = Permission::query()
            ->whereIn('name', array_column($permDefs, 'name'))
            ->pluck('id');

        $superadmin = Role::query()->where('name', 'superadmin')->first();
        if ($superadmin !== null) {
            $superadmin->permissions()->syncWithoutDetaching($allPriceListPermIds);
        }
    }
}
