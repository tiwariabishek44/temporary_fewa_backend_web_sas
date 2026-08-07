<?php

namespace Tests\Feature\Modules;

use App\Models\TenantModule;
use App\Support\Settings\Settings;
use Illuminate\Support\Facades\Event;
use Stancl\Tenancy\Events\TenantCreated;
use Stancl\Tenancy\Events\TenantDeleted;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\Feature\Tenancy\CreatesTenant;
use Tests\TestCase;

/**
 * `ncda_business_directory` is a tenant-exclusive module (manifest
 * `only_tenants => ['ncda']`): per the approved design
 * (docs/superpowers/specs/2026-07-03-ncda-business-directory-fork-design.md
 * §2), the allowlist "*bypasses* sector gating and hard-locks a module to
 * named tenant slugs" — NCDA's real sector membership is irrelevant to this
 * gate ("not needed for the gate (allowlist bypasses sector)").
 *
 * `createTestTenant()` (mirroring BusinessDirectoryInstallTest) assigns a
 * REAL sector ('cooperative' by default) — deliberately NOT null — and this
 * suite never adds `ncda_business_directory` to that sector's
 * `module_sector` pivot (impossible via ModuleSectorSeeder anyway, since the
 * manifest's `default_sectors => []` guarantees no sector is ever seeded
 * with this key). If the runtime gate merely screened out non-allowlisted
 * tenants and then fell through to the ordinary specialty-module sector
 * check, the "enabled" case below would fail even for the ncda tenant
 * (no sector ever contains this module key). Enabled-ness for an
 * allowlisted, installed tenant therefore proves the gate truly bypasses
 * the sector check, not merely that it happens to pass it.
 */
class NcdaBusinessDirectoryGateTest extends TestCase
{
    use CreatesTenant, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Event::fake([TenantCreated::class, TenantDeleted::class]);
    }

    public function test_enabled_for_installed_ncda_tenant(): void
    {
        $tenant = $this->createTestTenant('ncda');
        TenantModule::create(['tenant_id' => $tenant->id, 'module_key' => 'ncda_business_directory', 'is_installed' => true]);

        tenancy()->initialize($tenant);
        try {
            Settings::flushCache();
            $this->assertNotNull(
                $tenant->fresh()->sector,
                'guard: the ncda tenant must have a real (non-null) sector for this test to prove the sector-bypass, not just the no-sector fallback'
            );

            $this->assertTrue(Settings::isModuleEnabled('ncda_business_directory'));
        } finally {
            tenancy()->end();
        }
    }

    public function test_blocked_for_non_ncda_tenant_even_if_installed(): void
    {
        $tenant = $this->createTestTenant('othertenant');
        TenantModule::create(['tenant_id' => $tenant->id, 'module_key' => 'ncda_business_directory', 'is_installed' => true]);

        tenancy()->initialize($tenant);
        try {
            Settings::flushCache();
            $this->assertFalse(Settings::isModuleEnabled('ncda_business_directory'));
        } finally {
            tenancy()->end();
        }
    }
}
