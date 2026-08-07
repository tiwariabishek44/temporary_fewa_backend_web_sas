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
 * `availability_networks` (the "Medicine Availability Locator") is now a
 * tenant-exclusive module (`only_tenants => ['ncda']`), locked exactly like
 * `ncda_business_directory`. The runtime gate (Settings::isModuleEnabled) must
 * hard-lock it to the ncda tenant: enabled only for an installed ncda tenant,
 * disabled for every other tenant EVEN when the tenant has it installed.
 *
 * Mirrors NcdaBusinessDirectoryGateTest — the only_tenants allowlist bypasses
 * the sector gate, so an installed, allowlisted tenant proves the lock, and an
 * installed non-allowlisted tenant proves the block.
 *
 * The last test escalates the block from the Settings primitive to the REAL route
 * stack (`module:availability_networks` → CheckModuleEnabled) over an actual HTTP
 * request — see MedicinesGateTest for why that altitude is the load-bearing
 * regression guard (a re-added install-only fallback in CheckModuleEnabled would
 * leave every Settings-level assertion green while reopening the module on the
 * four prod tenants that still carry `tenant_module.is_installed = 1`).
 */
class AvailabilityNetworksGateTest extends TestCase
{
    use InitializesNcdaTenant, RefreshDatabase;

    private const MODULE = 'availability_networks';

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
                'availability_networks must be enabled for an installed ncda tenant',
            );
        } finally {
            tenancy()->end();
        }
    }

    public function test_blocked_for_non_ncda_tenant_even_if_installed(): void
    {
        $tenant = $this->createTestTenant('othertenant');
        TenantModule::create(['tenant_id' => $tenant->id, 'module_key' => self::MODULE, 'is_installed' => true]);

        tenancy()->initialize($tenant);
        try {
            Settings::flushCache();
            $this->assertFalse(
                Settings::isModuleEnabled(self::MODULE),
                'availability_networks must stay disabled for a non-ncda tenant even when installed',
            );
        } finally {
            tenancy()->end();
        }
    }

    /**
     * Real request through `module:availability_networks` (CheckModuleEnabled), as a
     * non-ncda tenant whose install state says "installed" on both authorities. 403
     * rather than 404 because the URI is under `api/*` — the middleware's API branch.
     */
    public function test_api_route_is_403_for_non_ncda_tenant_even_if_installed(): void
    {
        $this->withoutMiddleware([
            PreventAccessFromCentralDomains::class,
            InitializeTenancyByDomainOrSubdomain::class,
        ]);

        $this->initializeNcdaTenant('othertenant');

        // Both install-state authorities read by Settings::moduleInstalledState():
        // the app_settings fast-path mirror AND the tenant_module pivot.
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

        // `me/availability` sits in an `auth:sanctum` group, so authenticate first —
        // a 401 from the auth layer would prove nothing about the module lock.
        Sanctum::actingAs(User::factory()->create());

        $this->getJson('/api/v1/me/availability')->assertStatus(403);
    }
}
