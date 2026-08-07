<?php

namespace Database\Seeders;

use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Seeder;

class ProductListingsPermissionsSeeder extends Seeder
{
    public function run(): void
    {
        $permDefs = [
            ['name' => 'product_listings.view',              'display_name' => 'View product listings',           'group' => 'product_listings'],
            ['name' => 'product_listings.moderate',          'display_name' => 'Moderate product listings',       'group' => 'product_listings'],
            ['name' => 'product_listings.categories.manage', 'display_name' => 'Manage product categories',       'group' => 'product_listings'],
            ['name' => 'product_listings.settings.manage',   'display_name' => 'Manage product listing settings', 'group' => 'product_listings'],
        ];

        foreach ($permDefs as $def) {
            Permission::query()->updateOrCreate(
                ['name' => $def['name']],
                ['display_name' => $def['display_name'], 'group' => $def['group']]
            );
        }

        $ids = Permission::query()->whereIn('name', array_column($permDefs, 'name'))->pluck('id');
        $superadmin = Role::query()->where('name', 'superadmin')->first();
        if ($superadmin !== null) {
            $superadmin->permissions()->syncWithoutDetaching($ids);
        }
    }
}
