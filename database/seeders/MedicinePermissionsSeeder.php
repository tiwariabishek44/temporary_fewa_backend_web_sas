<?php

namespace Database\Seeders;

use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Seeder;

/**
 * Seeds the Medicines module permissions and grants them to superadmin.
 *
 * - medicines.manage:   CRUD on companies/generics/medicines/classification/lookups
 * - medicines.moderate: approve/reject member brand submissions, company claims and medicine claims
 *                       (Medicine Catalog v2, spec §8.3 — gates the Brands → Submissions/Claims sub-tabs)
 * - medicines.settings: edit the Medicines → Settings tab (capability matrix, moderation switches,
 *                       public visibility, communication matrix, catalog defaults)
 *
 * Fleet rule: deploy.sh does NOT run ModuleSectorSeeder, so new permissions must
 * be seeded explicitly (see reference_new_module_rollout_steps). Idempotent via
 * updateOrCreate / syncWithoutDetaching.
 */
class MedicinePermissionsSeeder extends Seeder
{
    public function run(): void
    {
        $permDefs = [
            ['name' => 'medicines.manage', 'display_name' => 'Manage medicines catalog (CRUD)', 'group' => 'medicines'],
            ['name' => 'medicines.moderate', 'display_name' => 'Moderate medicine submissions and claims', 'group' => 'medicines'],
            ['name' => 'medicines.settings', 'display_name' => 'Edit medicines catalog settings', 'group' => 'medicines'],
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
