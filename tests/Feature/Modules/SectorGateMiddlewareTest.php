<?php

namespace Tests\Feature\Modules;

use App\Http\Middleware\CheckModuleEnabled;
use App\Models\AppSetting;
use App\Models\ModuleSector;
use App\Models\Sector;
use App\Models\Tenant;
use App\Models\TenantModule;
use App\Support\Settings\Settings;
use Database\Seeders\SectorSeeder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Stancl\Tenancy\Events\TenantCreated;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * Contract for CheckModuleEnabled (sector-authoritative as of 2026-06-19):
 *   - The middleware is a SECTOR gate for specialty modules: a specialty
 *     module (config default_install=false) passes only when it is installed
 *     AND in the tenant's current sector. Removing it from the sector 404s
 *     its routes (this reverses the 2026-05-26 install-only contract, which
 *     let out-of-sector modules through and is the root cause of the
 *     visibility bug this fix closes).
 *   - Core modules (default_install=true) are exempt from the sector gate.
 *   - Modules that are NOT installed return 404 (web) / 403 (api).
 */
class SectorGateMiddlewareTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenant;

    private Sector $sector;

    protected function setUp(): void
    {
        parent::setUp();
        Event::fake([TenantCreated::class]);

        if (! Sector::where('key', 'cooperative')->exists()) {
            (new SectorSeeder)->run();
        }

        $this->sector = Sector::where('key', 'cooperative')->firstOrFail();
        $this->tenant = Tenant::create([
            'id' => 'gate-test',
            'name' => 'Gate Test',
            'slug' => 'gate-test',
            'admin_email' => 'a@b.com',
            'admin_name' => 'A',
            'sector_id' => $this->sector->id,
            'status' => 'active',
        ]);
        $this->tenant->setInternal('db_name', config('database.connections.mysql.database'));
        $this->tenant->save();

        tenancy()->initialize($this->tenant);

        // Tenant DB rows can survive between tests in this suite (the tenant
        // connection isn't wrapped by the refresh-database transaction).
        AppSetting::query()->whereIn('key', [
            'modules.press_releases', 'modules.cms_pages',
        ])->delete();
        TenantModule::query()->where('tenant_id', $this->tenant->id)
            ->whereIn('module_key', ['press_releases', 'cms_pages'])
            ->delete();

        Settings::flushCache();
    }

    protected function tearDown(): void
    {
        if (tenancy()->initialized) {
            tenancy()->end();
        }
        parent::tearDown();
    }

    private function dispatch(string $module, string $path = '/admin/something'): \Symfony\Component\HttpFoundation\Response
    {
        $middleware = new CheckModuleEnabled;
        $request = Request::create($path, 'GET');

        try {
            return $middleware->handle($request, fn () => response('ok', 200), $module);
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
            return response($e->getMessage(), $e->getStatusCode());
        }
    }

    public function test_not_installed_module_404s_for_web(): void
    {
        $response = $this->dispatch('press_releases', '/admin/press');

        $this->assertSame(404, $response->getStatusCode());
    }

    public function test_not_installed_module_403s_for_api(): void
    {
        $middleware = new CheckModuleEnabled;
        $request = Request::create('/api/v1/press-releases', 'GET');
        $response = $middleware->handle($request, fn () => response('ok', 200), 'press_releases');

        $this->assertSame(403, $response->getStatusCode());
        $this->assertStringContainsString('not installed', $response->getContent());
    }

    public function test_installed_module_passes(): void
    {
        ModuleSector::create([
            'sector_id' => $this->sector->id,
            'module_key' => 'press_releases',
            'override_default_install' => null,
            'sort_order' => 0,
        ]);
        TenantModule::create([
            'tenant_id' => $this->tenant->id,
            'module_key' => 'press_releases',
            'is_installed' => true,
            'installed_at' => now(),
        ]);
        Settings::flushCache();

        $response = $this->dispatch('press_releases', '/admin/press');

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame('ok', $response->getContent());
    }

    public function test_installed_but_orphaned_from_sector_now_404s(): void
    {
        // Sector-authoritative gate (2026-06-19): a specialty module that is
        // installed (tenant_module) but NOT in module_sector for the tenant's
        // sector — e.g. removed from the sector in the App Store — must now be
        // hidden. This is the exact prod scenario the fix closes: superadmin
        // drops the module from the sector and its routes must stop serving,
        // non-destructively (re-adding it to the sector restores access).
        TenantModule::create([
            'tenant_id' => $this->tenant->id,
            'module_key' => 'press_releases',
            'is_installed' => true,
            'installed_at' => now(),
        ]);
        Settings::flushCache();

        $response = $this->dispatch('press_releases', '/admin/press');

        $this->assertSame(
            404,
            $response->getStatusCode(),
            'Installed-but-out-of-sector specialty module must 404; the sector is now the access authority'
        );
    }

    public function test_installed_in_sector_module_passes(): void
    {
        // The happy path under the new contract: installed AND in the sector.
        ModuleSector::create([
            'sector_id' => $this->sector->id,
            'module_key' => 'press_releases',
            'override_default_install' => null,
            'sort_order' => 0,
        ]);
        TenantModule::create([
            'tenant_id' => $this->tenant->id,
            'module_key' => 'press_releases',
            'is_installed' => true,
            'installed_at' => now(),
        ]);
        Settings::flushCache();

        $response = $this->dispatch('press_releases', '/admin/press');

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame('ok', $response->getContent());
    }

    public function test_uninstalled_module_404s_even_if_sector_allows(): void
    {
        ModuleSector::create([
            'sector_id' => $this->sector->id,
            'module_key' => 'press_releases',
            'override_default_install' => null,
            'sort_order' => 0,
        ]);
        TenantModule::create([
            'tenant_id' => $this->tenant->id,
            'module_key' => 'press_releases',
            'is_installed' => false,
            'uninstalled_at' => now(),
        ]);
        Settings::flushCache();

        $response = $this->dispatch('press_releases', '/admin/press');

        $this->assertSame(404, $response->getStatusCode());
    }
}
