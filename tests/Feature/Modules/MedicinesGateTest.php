<?php

namespace Tests\Feature\Modules;

use App\Models\AppSetting;
use App\Models\TenantModule;
use App\Models\User;
use App\Support\Settings\Settings;
use Illuminate\Support\Facades\Event;
use Laravel\Sanctum\Sanctum;
use Stancl\Tenancy\Events\TenantCreated;
use Stancl\Tenancy\Events\TenantDeleted;
use Stancl\Tenancy\Middleware\InitializeTenancyByDomainOrSubdomain;
use Stancl\Tenancy\Middleware\PreventAccessFromCentralDomains;
use Tests\Concerns\InitializesNcdaTenant;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * `medicines` (the "Medicines Catalog") is now a tenant-exclusive module
 * (`only_tenants => ['ncda']`), locked exactly like `ncda_business_directory`
 * and `availability_networks`. The runtime gate (Settings::isModuleEnabled,
 * which backs the `module:medicines` route middleware and the admin nav) must
 * hard-lock it to the ncda tenant.
 *
 * The blocked-when-installed tests are the ones that matter most: in production
 * `medicines` is INSTALLED (tenant_module.is_installed = 1) on four non-ncda
 * tenants — all holding zero medicine rows — so the lock has to hold against
 * exactly that state rather than relying on the install pivot being absent.
 *
 * Two altitudes are covered on purpose:
 *   - the Settings::isModuleEnabled() primitive, and
 *   - the REAL route stack (`module:medicines` → CheckModuleEnabled) over an
 *     actual HTTP request, with BOTH install-state authorities (the app_settings
 *     mirror AND the tenant_module pivot) asserting installed=true.
 * The second is the regression guard for the whole lock: CheckModuleEnabled's
 * docblock warns against re-adding a tenant_module install-only fallback, and if
 * anyone ever did, every Settings-level test here would stay green while the
 * module silently reopened on exactly those four prod tenants. The 200 side of
 * this route is already proven by Tests\Feature\Api\V1\Medicines\MedicinesApiTest,
 * which drives the same endpoint inside an installed `ncda` tenant.
 */
class MedicinesGateTest extends TestCase
{
    use InitializesNcdaTenant, RefreshDatabase;

    private const MODULE = 'medicines';

    protected function setUp(): void
    {
        parent::setUp();
        Event::fake([TenantCreated::class, TenantDeleted::class]);
    }

    public function test_enabled_for_installed_ncda_tenant(): void
    {
        $tenant = $this->createTestTenant('ncda');
        TenantModule::create(['tenant_id' => $tenant->id, 'module_key' => self::MODULE, 'is_installed' => true]);

        tenancy()->initialize($tenant);
        try {
            Settings::flushCache();
            $this->assertTrue(
                Settings::isModuleEnabled(self::MODULE),
                'medicines must stay enabled for an installed ncda tenant',
            );
        } finally {
            tenancy()->end();
        }
    }

    public function test_blocked_for_non_ncda_tenant_even_if_installed(): void
    {
        // Mirrors prod: 002 / api / sagarmatha / namf all have the module
        // installed (0 rows) and must lose access to it.
        $tenant = $this->createTestTenant('othertenant');
        TenantModule::create(['tenant_id' => $tenant->id, 'module_key' => self::MODULE, 'is_installed' => true]);

        tenancy()->initialize($tenant);
        try {
            Settings::flushCache();
            $this->assertFalse(
                Settings::isModuleEnabled(self::MODULE),
                'medicines must be disabled for a non-ncda tenant even when tenant_module.is_installed = 1',
            );
        } finally {
            tenancy()->end();
        }
    }

    /**
     * The one that closes the loop: a REAL request to a `module:medicines` route,
     * as a non-ncda tenant whose install state says "installed" on both authorities.
     * CheckModuleEnabled must reject it — 403 (not 404) because the request is under
     * `api/*`, which is the branch the middleware takes for API routes.
     */
    public function test_api_route_is_403_for_non_ncda_tenant_even_if_installed(): void
    {
        $this->withoutMiddleware([
            PreventAccessFromCentralDomains::class,
            InitializeTenancyByDomainOrSubdomain::class,
        ]);

        $this->initializeNcdaTenant('othertenant');

        // Mirror prod on BOTH install-state authorities read by
        // Settings::moduleInstalledState(): the app_settings fast-path mirror and
        // the tenant_module pivot. Only the only_tenants allowlist may reject this.
        TenantModule::create([
            'tenant_id' => tenant()->id,
            'module_key' => self::MODULE,
            'is_installed' => true,
        ]);
        AppSetting::query()->updateOrCreate(
            ['key' => 'modules.'.self::MODULE],
            ['value_bool' => true],
        );
        Settings::flushCache();

        // Authenticate: the route is `['auth:sanctum', 'module:medicines']`, so an
        // anonymous request could 401 before the module gate ever runs and would
        // prove nothing about the lock.
        Sanctum::actingAs(User::factory()->create());

        $this->getJson('/api/v1/medicines')->assertStatus(403);
    }
}
