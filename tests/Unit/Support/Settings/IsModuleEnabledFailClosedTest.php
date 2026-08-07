<?php

namespace Tests\Unit\Support\Settings;

use App\Models\AppSetting;
use App\Models\Sector;
use App\Models\Tenant;
use App\Models\TenantModule;
use App\Support\Settings\Settings;
use Database\Seeders\SectorSeeder;
use Illuminate\Support\Facades\Event;
use Stancl\Tenancy\Events\TenantCreated;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class IsModuleEnabledFailClosedTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenant;

    protected function setUp(): void
    {
        parent::setUp();
        Event::fake([TenantCreated::class]);
        if (! Sector::where('key', 'cooperative')->exists()) {
            (new SectorSeeder())->run();
        }

        $sector = Sector::where('key', 'cooperative')->firstOrFail();
        $this->tenant = Tenant::create([
            'id' => 'fail-closed',
            'name' => 'Fail Closed',
            'slug' => 'fail-closed',
            'admin_email' => 'a@b.com',
            'admin_name' => 'A',
            'sector_id' => $sector->id,
            'status' => 'active',
        ]);
        $this->tenant->setInternal('db_name', config('database.connections.mysql.database'));
        $this->tenant->save();

        tenancy()->initialize($this->tenant);

        // Tenant DB rows survive between tests in this suite (the tenant
        // connection isn't wrapped by the refresh-database transaction), so
        // clear the keys we touch in each test up-front to keep them
        // independent.
        AppSetting::query()->whereIn('key', [
            'modules.cms_pages',
            'modules.press_releases',
        ])->delete();
        TenantModule::query()->where('tenant_id', $this->tenant->id)
            ->whereIn('module_key', ['cms_pages', 'press_releases'])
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

    public function test_explicit_true_in_app_settings_wins(): void
    {
        AppSetting::query()->updateOrCreate(['key' => 'modules.cms_pages'], ['value_bool' => true]);
        Settings::flushCache();

        $this->assertTrue(Settings::isModuleEnabled('cms_pages'));
    }

    public function test_explicit_false_in_app_settings_wins_over_pivot_true(): void
    {
        AppSetting::query()->updateOrCreate(['key' => 'modules.cms_pages'], ['value_bool' => false]);
        TenantModule::query()->updateOrCreate(
            ['tenant_id' => $this->tenant->id, 'module_key' => 'cms_pages'],
            ['is_installed' => true, 'installed_at' => now()]
        );
        Settings::flushCache();

        $this->assertFalse(
            Settings::isModuleEnabled('cms_pages'),
            'app_settings cache must win when explicitly set, even against the pivot — admins toggle features via Settings, the mirror catches up'
        );
    }

    public function test_missing_app_settings_falls_back_to_pivot_true(): void
    {
        TenantModule::query()->updateOrCreate(
            ['tenant_id' => $this->tenant->id, 'module_key' => 'cms_pages'],
            ['is_installed' => true, 'installed_at' => now()]
        );
        Settings::flushCache();

        $this->assertTrue(Settings::isModuleEnabled('cms_pages'));
    }

    public function test_missing_app_settings_falls_back_to_pivot_false(): void
    {
        TenantModule::query()->updateOrCreate(
            ['tenant_id' => $this->tenant->id, 'module_key' => 'press_releases'],
            ['is_installed' => false, 'uninstalled_at' => now()]
        );
        Settings::flushCache();

        $this->assertFalse(Settings::isModuleEnabled('press_releases'));
    }

    public function test_no_app_settings_no_pivot_row_falls_back_to_module_default_install_true(): void
    {
        // cms_pages has default_install=true in config/modules.php — a tenant
        // whose mirror was never seeded (legacy/imported) should still see it
        // as enabled by default.
        Settings::flushCache();

        $this->assertTrue(Settings::isModuleEnabled('cms_pages'));
    }

    public function test_no_app_settings_no_pivot_row_falls_back_to_module_default_install_false(): void
    {
        // press_releases has default_install=false — must fail closed.
        // The old behaviour defaulted to true for any unset key and silently
        // let press_releases routes through for tenants who never installed it.
        Settings::flushCache();

        $this->assertFalse(
            Settings::isModuleEnabled('press_releases'),
            'fail-closed: a non-default module with no signal at any layer must be denied'
        );
    }

    public function test_unknown_module_returns_false(): void
    {
        Settings::flushCache();

        $this->assertFalse(Settings::isModuleEnabled('this_module_does_not_exist'));
    }
}
