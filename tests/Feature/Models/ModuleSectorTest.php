<?php

namespace Tests\Feature\Models;

use App\Models\ModuleSector;
use App\Models\Sector;
use App\Support\Modules\ModuleRegistry;
use Database\Seeders\ModuleSectorSeeder;
use Database\Seeders\SectorSeeder;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class ModuleSectorTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        ModuleRegistry::flush();
        $this->seed(SectorSeeder::class);
    }

    public function test_seeder_attaches_wildcard_modules_to_all_sectors(): void
    {
        $this->seed(ModuleSectorSeeder::class);

        // 'cms_pages' has default_sectors=['*'] in production manifest, so it should
        // attach to all 5 sectors
        $cmsPivots = ModuleSector::where('module_key', 'cms_pages')->count();
        $this->assertSame(5, $cmsPivots);
    }

    public function test_seeder_attaches_explicit_modules_only_to_listed_sectors(): void
    {
        $this->seed(ModuleSectorSeeder::class);

        $legalKeys = ModuleSector::where('module_key', 'legal_documents')
            ->join('sectors', 'module_sector.sector_id', '=', 'sectors.id')
            ->pluck('sectors.key')->all();
        sort($legalKeys);
        $this->assertSame(['cooperative', 'ngo', 'trade'], $legalKeys);
    }

    public function test_seeder_is_idempotent(): void
    {
        $this->seed(ModuleSectorSeeder::class);
        $countBefore = ModuleSector::count();
        $this->seed(ModuleSectorSeeder::class);
        $this->assertSame($countBefore, ModuleSector::count());
    }

    public function test_unique_constraint_per_sector_module(): void
    {
        $sector = Sector::where('key', 'cooperative')->first();
        ModuleSector::create(['sector_id' => $sector->id, 'module_key' => 'foo']);
        $this->expectException(\Illuminate\Database\QueryException::class);
        ModuleSector::create(['sector_id' => $sector->id, 'module_key' => 'foo']);
    }
}
