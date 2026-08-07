<?php

namespace Database\Seeders;

use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Seeder;

/**
 * Seeds the three Member Types module permissions for existing tenants.
 *
 * Safe to re-run (idempotent via updateOrCreate / syncWithoutDetaching).
 * Run this after deploying the member_types module to add permissions to
 * existing tenant DBs without disrupting other roles. Mirrors LoanPermissionsSeeder.
 */
class MemberTypePermissionsSeeder extends Seeder
{
    public function run(): void
    {
        $permDefs = [
            ['name' => 'member_types.view',          'display_name' => 'View member types',          'group' => 'member_types'],
            ['name' => 'member_types.manage_entries', 'display_name' => 'Manage member type entries', 'group' => 'member_types'],
            ['name' => 'member_types.publish',        'display_name' => 'Publish member types',       'group' => 'member_types'],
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

        // Member types replace board/founding members, which board_editor manages.
        // Grant the new permissions so existing-tenant board_editor admins keep
        // access to the module on deploy day instead of being locked out.
        $boardEditor = Role::query()->where('name', 'board_editor')->first();
        if ($boardEditor !== null) {
            $boardEditor->permissions()->syncWithoutDetaching($allPermIds);
        }
    }
}
