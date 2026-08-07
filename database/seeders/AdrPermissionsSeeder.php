<?php

namespace Database\Seeders;

use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Seeder;

/**
 * Seeds the four ADR Reporting permissions and an "ADR Reviewer" role
 * that bundles the three review-side permissions.
 *
 * Uses the project's own Permission / Role Eloquent models (NOT Spatie).
 * Guard names are not used in this project's RBAC — roles/permissions belong
 * to the admin guard by convention only.
 *
 * Safe to re-run (idempotent via updateOrCreate / syncWithoutDetaching); never
 * detaches, so re-seeding on every deploy preserves admin-added permissions.
 */
class AdrPermissionsSeeder extends Seeder
{
    public function run(): void
    {
        $permDefs = [
            ['name' => 'adr.reports.view',       'display_name' => 'View ADR reports',              'group' => 'adr'],
            ['name' => 'adr.reports.feedback',    'display_name' => 'Send feedback on ADR reports',  'group' => 'adr'],
            ['name' => 'adr.reports.transition',  'display_name' => 'Transition ADR report status',  'group' => 'adr'],
            ['name' => 'adr.reports.export',      'display_name' => 'Export ADR reports',            'group' => 'adr'],
        ];

        foreach ($permDefs as $def) {
            Permission::query()->updateOrCreate(
                ['name' => $def['name']],
                ['display_name' => $def['display_name'], 'group' => $def['group']]
            );
        }

        // ADR Reviewer: can view, give feedback, and transition — but not export.
        $reviewerPerms = Permission::query()
            ->whereIn('name', [
                'adr.reports.view',
                'adr.reports.feedback',
                'adr.reports.transition',
            ])
            ->pluck('id');

        $reviewer = Role::query()->updateOrCreate(
            ['name' => 'adr_reviewer'],
            ['display_name' => 'ADR Reviewer']
        );
        // syncWithoutDetaching, NOT sync: this seeder now runs against every
        // tenant on every deploy (deploy.sh loop + backfill migration). A plain
        // sync() would strip any permission an admin later added to the
        // adr_reviewer role (e.g. adr.reports.export) on the next deploy. Grant
        // the three baseline permissions without ever detaching customizations —
        // matching the rest of the *PermissionsSeeder family.
        $reviewer->permissions()->syncWithoutDetaching($reviewerPerms);

        // Superadmin: grant all new permissions (matches how RolesAndPermissionsSeeder works).
        $allAdrPermIds = Permission::query()
            ->whereIn('name', array_column($permDefs, 'name'))
            ->pluck('id');

        $superadmin = Role::query()->where('name', 'superadmin')->first();
        if ($superadmin !== null) {
            $superadmin->permissions()->syncWithoutDetaching($allAdrPermIds);
        }
    }
}
