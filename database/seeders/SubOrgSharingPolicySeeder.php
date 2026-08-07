<?php

namespace Database\Seeders;

use App\Models\SubOrgSharingPolicy;
use Illuminate\Database\Seeder;

/**
 * Seeds default sub-org content-sharing policies from config('suborgs.sharing_defaults')
 * into the tenant-DB sub_org_sharing_policies table.
 *
 * Safe to re-run (idempotent via updateOrCreate keyed on module_key+direction).
 * Run this inside a tenant context, e.g. $tenant->run(fn () =>
 * (new SubOrgSharingPolicySeeder())->run()).
 */
class SubOrgSharingPolicySeeder extends Seeder
{
    public function run(): void
    {
        foreach ((array) config('suborgs.sharing_defaults', []) as $module => $directions) {
            foreach ($directions as $direction => $mode) {
                SubOrgSharingPolicy::query()->updateOrCreate(
                    ['module_key' => $module, 'direction' => $direction],
                    ['mode' => $mode],
                );
            }
        }
    }
}
