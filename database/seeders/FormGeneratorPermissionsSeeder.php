<?php

namespace Database\Seeders;

use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Seeder;

/**
 * Seeds the seven Form Generator module permissions for existing tenants.
 *
 * Safe to re-run (idempotent via updateOrCreate / syncWithoutDetaching).
 * Run this after deploying the form_generator module to add permissions to
 * existing tenant DBs without disrupting other roles. The full new-tenant /
 * local seeding still happens in RolesAndPermissionsSeeder; this seeder is the
 * deploy-time and module-install-time top-up for already-provisioned tenants.
 */
class FormGeneratorPermissionsSeeder extends Seeder
{
    public function run(): void
    {
        $permDefs = [
            ['name' => 'form_generator.view',               'display_name' => 'View forms',              'group' => 'form_generator'],
            ['name' => 'form_generator.create',             'display_name' => 'Create forms',            'group' => 'form_generator'],
            ['name' => 'form_generator.update',             'display_name' => 'Update forms',            'group' => 'form_generator'],
            ['name' => 'form_generator.delete',             'display_name' => 'Delete forms',            'group' => 'form_generator'],
            ['name' => 'form_generator.publish',            'display_name' => 'Publish or close forms',  'group' => 'form_generator'],
            ['name' => 'form_generator.submissions.view',   'display_name' => 'View form submissions',   'group' => 'form_generator'],
            ['name' => 'form_generator.submissions.export', 'display_name' => 'Export form submissions', 'group' => 'form_generator'],
        ];

        foreach ($permDefs as $def) {
            Permission::query()->updateOrCreate(
                ['name' => $def['name']],
                ['display_name' => $def['display_name'], 'group' => $def['group']]
            );
        }

        $allFormGeneratorPermIds = Permission::query()
            ->whereIn('name', array_column($permDefs, 'name'))
            ->pluck('id');

        $superadmin = Role::query()->where('name', 'superadmin')->first();
        if ($superadmin !== null) {
            $superadmin->permissions()->syncWithoutDetaching($allFormGeneratorPermIds);
        }
    }
}
