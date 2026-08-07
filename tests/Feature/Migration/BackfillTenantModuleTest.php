<?php

namespace Tests\Feature\Migration;

use App\Models\AppSetting;
use App\Models\TenantModule;
use Illuminate\Support\Facades\Event;
use Stancl\Tenancy\Events\TenantCreated;
use Stancl\Tenancy\Events\TenantDeleted;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\Feature\Tenancy\CreatesTenant;
use Tests\TestCase;

class BackfillTenantModuleTest extends TestCase
{
    use RefreshDatabase, CreatesTenant;

    protected function setUp(): void
    {
        parent::setUp();
        Event::fake([TenantCreated::class, TenantDeleted::class]);
    }

    public function test_backfill_creates_central_rows_from_tenant_app_settings(): void
    {
        $tenant = $this->createTestTenant('bfill', 'cooperative');
        $tenant->run(function () {
            AppSetting::create(['key' => 'modules.chats', 'value_bool' => true]);
            AppSetting::create(['key' => 'modules.cms_pages', 'value_bool' => true]);
            AppSetting::create(['key' => 'modules.gps_tracking', 'value_bool' => false]);
        });

        \App\Support\Modules\BackfillTenantModuleFromAppSettings::run();

        $rows = TenantModule::where('tenant_id', $tenant->id)->pluck('is_installed', 'module_key')->all();
        $this->assertSame(true, $rows['chats']);
        $this->assertSame(true, $rows['cms_pages']);
        $this->assertSame(false, $rows['gps_tracking']);
    }

    public function test_backfill_skips_unknown_module_keys(): void
    {
        $tenant = $this->createTestTenant('bfill2', 'cooperative');
        $tenant->run(function () {
            AppSetting::create(['key' => 'modules.fake_module', 'value_bool' => true]);
        });

        \App\Support\Modules\BackfillTenantModuleFromAppSettings::run();

        $this->assertNull(TenantModule::where('module_key', 'fake_module')->first());
    }
}
