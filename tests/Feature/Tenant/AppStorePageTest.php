<?php

namespace Tests\Feature\Tenant;

use App\Livewire\Admin\AppStorePage;
use App\Models\AdminUser;
use App\Services\Modules\ModuleStateService;
use App\Support\Modules\ModuleRegistry;
use Database\Seeders\ModuleSectorSeeder;
use Database\Seeders\SectorSeeder;
use Illuminate\Support\Facades\Event;
use Livewire\Livewire;
use Stancl\Tenancy\Events\TenantCreated;
use Stancl\Tenancy\Events\TenantDeleted;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\Feature\Tenancy\CreatesTenant;
use Tests\TestCase;

class AppStorePageTest extends TestCase
{
    use CreatesTenant, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Event::fake([TenantCreated::class, TenantDeleted::class]);
        ModuleRegistry::flush();
        $this->seed([SectorSeeder::class, ModuleSectorSeeder::class]);
    }

    public function test_lists_modules_in_tenant_sector(): void
    {
        $tenant = $this->createTestTenant('appstore', 'tourism');
        $this->actingAsTenantAdmin($tenant);

        try {
            $component = Livewire::test(AppStorePage::class);
            // tourism includes gps_tracking + business_directory; not legal_documents (cooperative/ngo/trade only)
            $component->assertSee('GPS Tracking')->assertDontSee('Legal Documents');
        } finally {
            tenancy()->end();
        }
    }

    public function test_install_blocked_when_dependency_missing(): void
    {
        $tenant = $this->createTestTenant('depmiss', 'cooperative');

        $service = app(ModuleStateService::class);
        $this->expectException(\App\Services\Modules\Exceptions\MissingDependenciesException::class);
        $service->setInstalled($tenant, 'fund_raiser', true);
    }

    public function test_uninstall_blocked_when_dependents_installed(): void
    {
        $tenant = $this->createTestTenant('uninstallblk', 'cooperative');
        $service = app(ModuleStateService::class);
        $service->setInstalled($tenant, 'payments', true);
        $service->setInstalled($tenant, 'fund_raiser', true);

        $this->expectException(\App\Services\Modules\Exceptions\HasDependentsException::class);
        $service->setInstalled($tenant, 'payments', false);
    }

    private function actingAsTenantAdmin($tenant): void
    {
        tenancy()->initialize($tenant);
        $admin = AdminUser::firstOrCreate(
            ['email' => 'admin@test.example'],
            ['name' => 'Admin', 'username' => 'admin_test', 'password' => bcrypt('x'), 'is_active' => true],
        );
        $this->actingAs($admin, 'admin');
    }
}
