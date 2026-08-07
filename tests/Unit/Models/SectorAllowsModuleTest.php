<?php

namespace Tests\Unit\Models;

use App\Models\ModuleSector;
use App\Models\Sector;
use App\Models\Tenant;
use Database\Seeders\SectorSeeder;
use Illuminate\Support\Facades\Event;
use Stancl\Tenancy\Events\TenantCreated;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class SectorAllowsModuleTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Event::fake([TenantCreated::class]);
        if (! Sector::where('key', 'cooperative')->exists()) {
            (new SectorSeeder())->run();
        }
    }

    public function test_sector_allows_module_when_pivot_row_exists(): void
    {
        $sector = Sector::where('key', 'cooperative')->firstOrFail();
        ModuleSector::create([
            'sector_id' => $sector->id,
            'module_key' => 'press_releases',
            'override_default_install' => null,
            'sort_order' => 0,
        ]);

        $this->assertTrue($sector->allowsModule('press_releases'));
    }

    public function test_sector_denies_module_when_pivot_row_missing(): void
    {
        $sector = Sector::where('key', 'cooperative')->firstOrFail();

        $this->assertFalse($sector->allowsModule('this_module_does_not_belong_to_sector'));
    }

    public function test_tenant_sector_allows_module_delegates_to_sector(): void
    {
        $sector = Sector::where('key', 'cooperative')->firstOrFail();
        ModuleSector::create([
            'sector_id' => $sector->id,
            'module_key' => 'fund_raiser',
            'override_default_install' => null,
            'sort_order' => 0,
        ]);

        $tenant = Tenant::create([
            'id' => 'sect-allows',
            'name' => 'Sect Allows',
            'slug' => 'sect-allows',
            'admin_email' => 'a@b.com',
            'admin_name' => 'A',
            'sector_id' => $sector->id,
            'status' => 'active',
        ]);

        $this->assertTrue($tenant->fresh()->sectorAllowsModule('fund_raiser'));
        $this->assertFalse($tenant->fresh()->sectorAllowsModule('not_in_sector'));
    }

    public function test_tenant_with_no_sector_denies_all_modules(): void
    {
        $tenant = Tenant::create([
            'id' => 'no-sect',
            'name' => 'No Sect',
            'slug' => 'no-sect',
            'admin_email' => 'a@b.com',
            'admin_name' => 'A',
            'sector_id' => null,
            'status' => 'active',
        ]);

        $this->assertFalse($tenant->fresh()->sectorAllowsModule('cms_pages'));
    }

    public function test_allowed_module_keys_is_memoized_per_instance(): void
    {
        $sector = Sector::where('key', 'cooperative')->firstOrFail();
        ModuleSector::create([
            'sector_id' => $sector->id,
            'module_key' => 'announcement_banner',
            'override_default_install' => null,
            'sort_order' => 0,
        ]);

        $first = $sector->allowedModuleKeys();

        // Mutate the pivot after the first read — memoized result should not
        // see the new row until a fresh model instance is loaded.
        ModuleSector::create([
            'sector_id' => $sector->id,
            'module_key' => 'ad_banner',
            'override_default_install' => null,
            'sort_order' => 0,
        ]);

        $this->assertSame($first, $sector->allowedModuleKeys());
        $this->assertNotContains('ad_banner', $sector->allowedModuleKeys());

        // Fresh instance picks up the new state.
        $this->assertContains('ad_banner', $sector->fresh()->allowedModuleKeys());
    }
}
