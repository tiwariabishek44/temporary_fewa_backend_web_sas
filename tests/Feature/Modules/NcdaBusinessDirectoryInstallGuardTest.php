<?php

namespace Tests\Feature\Modules;

use App\Services\Modules\Exceptions\SectorDoesNotAllowException;
use App\Services\Modules\ModuleStateService;
use App\Support\Modules\ModuleRegistry;
use Illuminate\Support\Facades\Event;
use Stancl\Tenancy\Events\TenantCreated;
use Stancl\Tenancy\Events\TenantDeleted;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\Feature\Tenancy\CreatesTenant;
use Tests\TestCase;

/**
 * Install-time counterpart to NcdaBusinessDirectoryGateTest (which covers the
 * request-time Settings::isModuleEnabled() gate). This suite proves
 * ModuleStateService::guardSectorAllowsModule() itself honours the
 * `only_tenants` allowlist: an allowlisted tenant can install the module
 * regardless of its (real, non-null) sector's module_sector pivot, and every
 * other tenant is refused with SectorDoesNotAllowException — never falling
 * through to the ordinary sector check.
 */
class NcdaBusinessDirectoryInstallGuardTest extends TestCase
{
    use CreatesTenant, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Event::fake([TenantCreated::class, TenantDeleted::class]);
        ModuleRegistry::flush();
    }

    public function test_ncda_can_install_fork_regardless_of_sector(): void
    {
        $tenant = $this->createTestTenant('ncda');

        app(ModuleStateService::class)->setInstalled($tenant, 'ncda_business_directory', true);

        $this->assertDatabaseHas('tenant_module', [
            'tenant_id' => $tenant->id,
            'module_key' => 'ncda_business_directory',
            'is_installed' => true,
        ]);
    }

    public function test_non_ncda_tenant_refused(): void
    {
        $tenant = $this->createTestTenant('othertenant');

        $this->expectException(SectorDoesNotAllowException::class);

        app(ModuleStateService::class)->setInstalled($tenant, 'ncda_business_directory', true);
    }
}
