<?php

namespace Database\Seeders;

use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Seeder;

/**
 * Seeds the six Loan module permissions for existing tenants.
 *
 * Safe to re-run (idempotent via updateOrCreate / syncWithoutDetaching).
 * Run this after deploying the loans module to add permissions to existing
 * tenant DBs without disrupting other roles.
 */
class LoanPermissionsSeeder extends Seeder
{
    public function run(): void
    {
        $permDefs = [
            ['name' => 'loans.view',           'display_name' => 'View loans',            'group' => 'loans'],
            ['name' => 'loans.create',         'display_name' => 'Create loans',           'group' => 'loans'],
            ['name' => 'loans.update',         'display_name' => 'Update loans',           'group' => 'loans'],
            ['name' => 'loans.record_payment', 'display_name' => 'Record loan repayments', 'group' => 'loans'],
            ['name' => 'loans.delete',         'display_name' => 'Delete loans',           'group' => 'loans'],
            ['name' => 'loans.view_reports',   'display_name' => 'View loan reports',      'group' => 'loans'],
            ['name' => 'loans.settings.manage','display_name' => 'Manage loan settings',   'group' => 'loans'],
        ];

        foreach ($permDefs as $def) {
            Permission::query()->updateOrCreate(
                ['name' => $def['name']],
                ['display_name' => $def['display_name'], 'group' => $def['group']]
            );
        }

        $allLoanPermIds = Permission::query()
            ->whereIn('name', array_column($permDefs, 'name'))
            ->pluck('id');

        $superadmin = Role::query()->where('name', 'superadmin')->first();
        if ($superadmin !== null) {
            $superadmin->permissions()->syncWithoutDetaching($allLoanPermIds);
        }
    }
}
