<?php

namespace Tests\Unit\Support\Settings;

use App\Models\AppSetting;
use App\Models\ModuleSector;
use App\Models\Sector;
use App\Models\Tenant;
use App\Models\TenantModule;
use App\Support\Settings\Settings;
use Database\Seeders\SectorSeeder;
use Illuminate\Support\Facades\Event;
use Stancl\Tenancy\Events\TenantCreated;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * Per-tenant feature-gating primitive: the `sector_exempt` manifest flag.
 *
 * A specialty module (config default_install=false) flagged sector_exempt=true
 * — and NOT `only_tenants`-locked — gates PURELY on the per-tenant install
 * state; the SHARED sector gate is bypassed:
 *
 *   - Installed for a tenant  → enabled, EVEN with no module_sector row.
 *     (Contrast IsModuleEnabledSectorGateTest, where a non-exempt specialty
 *      module in the same installed-but-out-of-sector state is DISABLED.)
 *   - Not installed for a tenant → disabled everywhere.
 *   - Never auto-installs (default_install=false).
 *
 * These pure-primitive cases use a CONFIG-INJECTED fake module so they stay
 * independent of any particular manifest entry. Historically the real
 * `availability_networks` module was used as the example, but it is now ALSO
 * `only_tenants => ['ncda']`-locked — and only_tenants is checked FIRST in
 * Settings::isModuleEnabled() and short-circuits before the sector_exempt
 * branch. availability_networks' tenant-lock behaviour is proven in
 * AvailabilityNetworksGateTest / OnlyTenantsModuleVisibilityLockTest; here we
 * keep it only to assert the manifest still declares the belt-and-suspenders
 * flag and that its public route resolves absolutely.
 */
class IsModuleEnabledSectorExemptTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenant;

    private Sector $sector;

    /** Real manifest module (now only_tenants-locked; kept for manifest+route assertions). */
    private const MODULE = 'availability_networks';

    /** Config-injected fake used to exercise the pure sector_exempt primitive. */
    private const EXEMPT = 'demo_sector_exempt';

    protected function setUp(): void
    {
        parent::setUp();
        Event::fake([TenantCreated::class]);

        // Inject a pure sector_exempt module (no only_tenants) so the primitive
        // is tested in isolation from the real manifest.
        config(['modules.'.self::EXEMPT => [
            'name' => 'Demo Sector Exempt',
            'default_sectors' => [],
            'default_install' => false,
            'sector_exempt' => true,
            'plan_capability' => null,
        ]]);

        if (! Sector::where('key', 'cooperative')->exists()) {
            (new SectorSeeder)->run();
        }

        $this->sector = Sector::where('key', 'cooperative')->firstOrFail();
        $this->tenant = Tenant::create([
            'id' => 'sector-exempt',
            'name' => 'Sector Exempt',
            'slug' => 'sector-exempt',
            'admin_email' => 'a@b.com',
            'admin_name' => 'A',
            'sector_id' => $this->sector->id,
            'status' => 'active',
        ]);
        $this->tenant->setInternal('db_name', config('database.connections.mysql.database'));
        $this->tenant->save();

        tenancy()->initialize($this->tenant);

        // Tenant DB rows survive between tests (the tenant connection is not
        // wrapped by the refresh-database transaction); clear the touched keys.
        AppSetting::query()->whereIn('key', ['modules.'.self::MODULE, 'modules.'.self::EXEMPT])->delete();
        TenantModule::query()->where('tenant_id', $this->tenant->id)
            ->whereIn('module_key', [self::MODULE, self::EXEMPT])->delete();
        ModuleSector::query()->where('sector_id', $this->sector->id)
            ->whereIn('module_key', [self::MODULE, self::EXEMPT])->delete();

        Settings::flushCache();
    }

    protected function tearDown(): void
    {
        if (tenancy()->initialized) {
            tenancy()->end();
        }
        parent::tearDown();
    }

    private function installInTenant(string $module): void
    {
        TenantModule::query()->updateOrCreate(
            ['tenant_id' => $this->tenant->id, 'module_key' => $module],
            ['is_installed' => true, 'installed_at' => now()]
        );
        Settings::flushCache();
    }

    public function test_manifest_declares_the_flag_and_stays_non_default_install(): void
    {
        $this->assertTrue(
            (bool) config('modules.'.self::MODULE.'.sector_exempt'),
            'availability_networks must keep sector_exempt=true (belt-and-suspenders)'
        );
        $this->assertFalse(
            (bool) config('modules.'.self::MODULE.'.default_install'),
            'a one-tenant module must NOT auto-install'
        );
        // The real lock: availability_networks is now hard-locked to ncda.
        $this->assertSame(
            ['ncda'],
            config('modules.'.self::MODULE.'.only_tenants'),
            'availability_networks must be only_tenants-locked to ncda'
        );
    }

    public function test_sector_exempt_module_installed_but_out_of_sector_is_enabled(): void
    {
        // THE PRIMITIVE: installed for THIS tenant, deliberately NOT in the
        // sector. A non-exempt specialty module would be DISABLED here (see
        // IsModuleEnabledSectorGateTest::test_specialty_..._out_of_sector).
        $this->installInTenant(self::EXEMPT);

        $this->assertFalse(
            $this->sector->fresh()->allowsModule(self::EXEMPT),
            'guard: module must NOT be in the sector for this test to mean anything'
        );
        $this->assertTrue(
            Settings::isModuleEnabled(self::EXEMPT),
            'sector_exempt module gates purely on install state — sector is bypassed'
        );
    }

    public function test_sector_exempt_module_not_installed_is_disabled(): void
    {
        // A tenant that never had it installed: invisible everywhere.
        $this->assertFalse(
            Settings::isModuleEnabled(self::EXEMPT),
            'a sector_exempt module that is not installed must stay off'
        );
    }

    public function test_enabled_modules_reflects_install_state_for_exempt_module(): void
    {
        $this->assertFalse(Settings::enabledModules()[self::EXEMPT] ?? true);

        $this->installInTenant(self::EXEMPT);

        $this->assertTrue(
            Settings::enabledModules()[self::EXEMPT] ?? false,
            'enabledModules() (drives admin + public nav) must advertise the installed exempt module'
        );
    }

    public function test_public_show_route_yields_absolute_tenant_url(): void
    {
        // The per-row copy-link URL must be an absolute URL for the public map.
        $url = route('public.availability.show', 'my-network');

        $this->assertStringStartsWith('http', $url);
        $this->assertStringEndsWith('/availability/my-network', $url);
    }
}
