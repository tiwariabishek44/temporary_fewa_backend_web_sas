<?php

namespace Database\Seeders;

use App\Models\ModuleSector;
use App\Models\Sector;
use App\Support\Modules\ModuleRegistry;
use Illuminate\Database\Seeder;

class ModuleSectorSeeder extends Seeder
{
    public function run(): void
    {
        $sectorByKey = Sector::pluck('id', 'key');

        foreach (ModuleRegistry::all() as $module) {
            // Tenant-locked modules (`only_tenants`) must never be seeded into
            // any sector pivot — that stray row is what would leak them into
            // sibling tenants. Their `default_sectors => []` already prevents
            // this implicitly; this guard makes the invariant explicit and
            // self-documenting, independent of default_sectors.
            if ($module->onlyTenants !== []) {
                continue;
            }

            $sectorKeys = in_array('*', $module->defaultSectors, true)
                ? $sectorByKey->keys()->all()
                : $module->defaultSectors;

            foreach ($sectorKeys as $sectorKey) {
                if (! $sectorByKey->has($sectorKey)) {
                    continue; // skip unknown sector keys
                }

                ModuleSector::updateOrCreate(
                    ['sector_id' => $sectorByKey[$sectorKey], 'module_key' => $module->key],
                    [] // no extra fields on first seed
                );
            }
        }
    }
}
