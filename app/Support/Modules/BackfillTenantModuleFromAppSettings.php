<?php

namespace App\Support\Modules;

use App\Models\Tenant;
use App\Models\TenantModule;

class BackfillTenantModuleFromAppSettings
{
    /** Idempotent. Reads each tenant's AppSetting modules.* rows and upserts central pivot. */
    public static function run(): array
    {
        $stats = ['tenants' => 0, 'rows' => 0, 'skipped_unknown' => 0];

        Tenant::all()->each(function (Tenant $tenant) use (&$stats) {
            $stats['tenants']++;

            try {
                $tenant->run(function () use ($tenant, &$stats) {
                    $rows = \DB::table('app_settings')
                        ->where('key', 'like', 'modules.%')
                        ->get();

                    foreach ($rows as $row) {
                        $key = substr($row->key, strlen('modules.'));
                        if (! ModuleRegistry::exists($key)) {
                            $stats['skipped_unknown']++;
                            continue;
                        }
                        TenantModule::updateOrCreate(
                            ['tenant_id' => $tenant->id, 'module_key' => $key],
                            [
                                'is_installed' => (bool) $row->value_bool,
                                'installed_at' => $row->value_bool ? now() : null,
                                'install_metadata' => ['backfilled' => true, 'source' => 'app_settings'],
                            ]
                        );
                        $stats['rows']++;
                    }
                });
            } catch (\Throwable $e) {
                // log + continue — don't let one bad tenant kill the whole backfill
                \Log::warning("BackfillTenantModuleFromAppSettings: tenant {$tenant->id} skipped: " . $e->getMessage());
            }
        });

        return $stats;
    }
}
