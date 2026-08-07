<?php

namespace Tests\Unit\Services;

use App\Events\ModuleStateChanged;
use App\Models\TenantModule;
use App\Services\Modules\ModuleStateService;
use App\Support\Modules\ModuleRegistry;
use Illuminate\Support\Facades\Event;
use Stancl\Tenancy\Events\TenantCreated;
use Stancl\Tenancy\Events\TenantDeleted;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\Feature\Tenancy\CreatesTenant;
use Tests\TestCase;

class ModuleStateServiceTest extends TestCase
{
    use RefreshDatabase, CreatesTenant;

    protected function setUp(): void
    {
        parent::setUp();
        Event::fake([TenantCreated::class, TenantDeleted::class]);
        ModuleRegistry::flush();
    }

    public function test_set_installed_creates_pivot_and_dispatches_event(): void
    {
        $tenant = $this->createTestTenant();
        Event::fake([ModuleStateChanged::class]);

        app(ModuleStateService::class)->setInstalled($tenant, 'chats', true);

        $row = TenantModule::where('tenant_id', $tenant->id)->where('module_key', 'chats')->first();
        $this->assertNotNull($row);
        $this->assertTrue($row->is_installed);
        $this->assertNotNull($row->installed_at);

        Event::assertDispatched(ModuleStateChanged::class, function (ModuleStateChanged $e) use ($tenant) {
            return $e->tenant->id === $tenant->id
                && $e->moduleKey === 'chats'
                && $e->isInstalled === true;
        });
    }

    public function test_set_uninstalled_updates_pivot_and_clears_installed_at(): void
    {
        $tenant = $this->createTestTenant();
        $service = app(ModuleStateService::class);
        $service->setInstalled($tenant, 'chats', true);
        $service->setInstalled($tenant, 'chats', false);

        $row = TenantModule::where('tenant_id', $tenant->id)->where('module_key', 'chats')->first();
        $this->assertFalse($row->is_installed);
        $this->assertNotNull($row->uninstalled_at);
    }

    public function test_install_unknown_module_throws(): void
    {
        $tenant = $this->createTestTenant();
        $this->expectException(\InvalidArgumentException::class);
        app(ModuleStateService::class)->setInstalled($tenant, 'does_not_exist', true);
    }

    public function test_install_with_unmet_requires_throws(): void
    {
        $tenant = $this->createTestTenant();
        $this->expectException(\App\Services\Modules\Exceptions\MissingDependenciesException::class);
        app(ModuleStateService::class)->setInstalled($tenant, 'fund_raiser', true);
    }

    public function test_install_after_dependency_satisfied_succeeds(): void
    {
        $tenant = $this->createTestTenant();
        $service = app(ModuleStateService::class);
        $service->setInstalled($tenant, 'payments', true);
        $service->setInstalled($tenant, 'fund_raiser', true);

        $this->assertTrue(TenantModule::where('tenant_id', $tenant->id)->where('module_key', 'fund_raiser')->first()->is_installed);
    }

    public function test_uninstall_blocked_when_dependents_installed(): void
    {
        $tenant = $this->createTestTenant();
        $service = app(ModuleStateService::class);
        $service->setInstalled($tenant, 'payments', true);
        $service->setInstalled($tenant, 'fund_raiser', true);

        $this->expectException(\App\Services\Modules\Exceptions\HasDependentsException::class);
        $service->setInstalled($tenant, 'payments', false);
    }
}
