<?php

namespace App\Support\Modules;

use Illuminate\Support\Facades\DB;

class BackfillTenantSectors
{
    public static function run(): void
    {
        $genericId = DB::connection('central')->table('sectors')->where('key', 'generic')->value('id');
        if (! $genericId) {
            return;
        }
        DB::connection('central')->table('tenants')->whereNull('sector_id')->update(['sector_id' => $genericId]);
    }
}
