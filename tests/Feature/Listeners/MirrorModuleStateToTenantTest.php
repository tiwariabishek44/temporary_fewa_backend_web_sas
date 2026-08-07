<?php

namespace Tests\Feature\Listeners;

use App\Events\ModuleStateChanged;
use App\Listeners\MirrorModuleStateToTenant;
use App\Models\AppSetting;
use App\Support\Modules\ModuleRegistry;
use Illuminate\Support\Facades\Event;
use Stancl\Tenancy\Events\TenantCreated;
use Stancl\Tenancy\Events\TenantDeleted;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\Feature\Tenancy\CreatesTenant;
use Tests\TestCase;

class MirrorModuleStateToTenantTest extends TestCase
{
    use RefreshDatabase, CreatesTenant;

    protected function setUp(): void
    {
        parent::setUp();
        Event::fake([TenantCreated::class, TenantDeleted::class]);
        ModuleRegistry::flush();
    }

    public function test_listener_writes_appsetting_in_tenant_context(): void
    {
        $tenant = $this->createTestTenant();
        // Tenant DB (lak_101) is not in connectionsToTransact, so wipe any
        // residue from a prior test run before asserting.
        $tenant->run(fn () => AppSetting::where('key', 'modules.chats')->delete());

        $event = new ModuleStateChanged($tenant, 'chats', true);

        app(MirrorModuleStateToTenant::class)->handle($event);

        $tenant->run(function () {
            $row = AppSetting::where('key', 'modules.chats')->first();
            $this->assertNotNull($row);
            $this->assertTrue((bool) $row->value_bool);
        });
    }

    public function test_listener_overwrites_existing_appsetting_on_uninstall(): void
    {
        $tenant = $this->createTestTenant();
        // Tenant DB persists across tests; reset the row deterministically.
        $tenant->run(function () {
            AppSetting::where('key', 'modules.chats')->delete();
            AppSetting::create(['key' => 'modules.chats', 'value_bool' => true]);
        });

        app(MirrorModuleStateToTenant::class)->handle(new ModuleStateChanged($tenant, 'chats', false));

        $tenant->run(function () {
            $this->assertFalse((bool) AppSetting::where('key', 'modules.chats')->first()->value_bool);
        });
    }
}
