<?php

namespace Tests\Feature\Modules;

use App\Models\ModuleSector;
use App\Models\Sector;
use App\Models\Tenant;
use App\Models\TenantModule;
use App\Services\Modules\Exceptions\SectorDoesNotAllowException;
use App\Services\Modules\ModuleStateService;
use App\Support\Modules\ModuleRegistry;
use Database\Seeders\SectorSeeder;
use Illuminate\Support\Facades\Event;
use Stancl\Tenancy\Events\TenantCreated;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * Sector enforcement at install time. The request-time middleware is
 * permissive for already-installed modules (so existing tenants don't see
 * orphan 404s); this service is where NEW orphans are blocked from
 * entering the system.
 */
class ModuleStateServiceSectorGuardTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenant;
    private Sector $sector;

    protected function setUp(): void
    {
        parent::setUp();
        Event::fake([TenantCreated::class]);
        ModuleRegistry::flush();

        if (! Sector::where('key', 'cooperative')->exists()) {
            (new SectorSeeder())->run();
        }

        $this->sector = Sector::where('key', 'cooperative')->firstOrFail();
        $this->tenant = Tenant::create([
            'id' => 'sector-guard',
            'name' => 'Sector Guard',
            'slug' => 'sector-guard',
            'admin_email' => 'a@b.com',
            'admin_name' => 'A',
            'sector_id' => $this->sector->id,
            'status' => 'active',
        ]);
        $this->tenant->setInternal('db_name', config('database.connections.mysql.database'));
        $this->tenant->save();
    }

    public function test_install_rejected_when_sector_does_not_list_module(): void
    {
        // No module_sector row for (cooperative, gps_tracking) — sector
        // denies the install regardless of whether the module is in the
        // manifest at all.
        ModuleSector::query()
            ->where('sector_id', $this->sector->id)
            ->where('module_key', 'press_releases')
            ->delete();

        $this->expectException(SectorDoesNotAllowException::class);

        app(ModuleStateService::class)
            ->setInstalled($this->tenant->fresh(), 'press_releases', true);
    }

    public function test_install_allowed_when_pivot_row_exists(): void
    {
        ModuleSector::query()->updateOrCreate(
            ['sector_id' => $this->sector->id, 'module_key' => 'press_releases'],
            ['override_default_install' => null, 'sort_order' => 0]
        );

        app(ModuleStateService::class)
            ->setInstalled($this->tenant->fresh(), 'press_releases', true);

        $this->assertDatabaseHas('tenant_module', [
            'tenant_id' => $this->tenant->id,
            'module_key' => 'press_releases',
            'is_installed' => true,
        ]);
    }

    public function test_uninstall_does_not_check_sector(): void
    {
        // First install (will allow via pivot row), then remove pivot row,
        // then uninstall. Uninstall must succeed — sector check only
        // applies to installs.
        ModuleSector::query()->updateOrCreate(
            ['sector_id' => $this->sector->id, 'module_key' => 'press_releases'],
            ['override_default_install' => null, 'sort_order' => 0]
        );

        $service = app(ModuleStateService::class);
        $service->setInstalled($this->tenant->fresh(), 'press_releases', true);

        ModuleSector::query()
            ->where('sector_id', $this->sector->id)
            ->where('module_key', 'press_releases')
            ->delete();

        $service->setInstalled($this->tenant->fresh(), 'press_releases', false);

        $this->assertDatabaseHas('tenant_module', [
            'tenant_id' => $this->tenant->id,
            'module_key' => 'press_releases',
            'is_installed' => false,
        ]);
    }
}
