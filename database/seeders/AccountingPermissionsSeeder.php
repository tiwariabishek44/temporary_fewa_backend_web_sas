<?php

namespace Database\Seeders;

use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Seeder;

/**
 * Seeds the seven Accounting module permissions for existing tenants.
 *
 * Idempotent (updateOrCreate + syncWithoutDetaching). Run after installing
 * the accounting module on a tenant — does not disrupt other roles.
 */
class AccountingPermissionsSeeder extends Seeder
{
    public function run(): void
    {
        $permDefs = [
            ['name' => 'accounting.view',              'display_name' => 'View accounting transactions and dashboard', 'group' => 'accounting'],
            ['name' => 'accounting.create',            'display_name' => 'Create transactions',                         'group' => 'accounting'],
            ['name' => 'accounting.update',            'display_name' => 'Edit manual transactions',                    'group' => 'accounting'],
            ['name' => 'accounting.delete',            'display_name' => 'Void transactions',                            'group' => 'accounting'],
            ['name' => 'accounting.view_reports',      'display_name' => 'View reports and exports',                    'group' => 'accounting'],
            ['name' => 'accounting.manage_categories', 'display_name' => 'Manage categories and settings',              'group' => 'accounting'],
            ['name' => 'accounting.export',            'display_name' => 'Download CSV / XLSX',                          'group' => 'accounting'],
        ];

        foreach ($permDefs as $def) {
            Permission::query()->updateOrCreate(
                ['name' => $def['name']],
                ['display_name' => $def['display_name'], 'group' => $def['group']]
            );
        }

        $allPermIds = Permission::query()
            ->whereIn('name', array_column($permDefs, 'name'))
            ->pluck('id');

        $superadmin = Role::query()->where('name', 'superadmin')->first();
        if ($superadmin !== null) {
            $superadmin->permissions()->syncWithoutDetaching($allPermIds);
        }
    }
}
