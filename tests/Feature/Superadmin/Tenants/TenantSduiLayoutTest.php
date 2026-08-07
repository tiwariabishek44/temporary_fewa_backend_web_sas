<?php

namespace Tests\Feature\Superadmin\Tenants;

use App\Livewire\Superadmin\Tenants\TenantDetail;
use App\Models\SduiLayout;
use App\Models\SuperadminUser;
use App\Models\Tenant;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\URL;
use Livewire\Livewire;
use Stancl\Tenancy\Events\TenantCreated;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class TenantSduiLayoutTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Pin the transacted connections to explicit names so teardown doesn't
     * blow up when the default connection is flipped to a tenant DB by
     * TenantDetail's render (same pattern as TenantDetailMobileUiTabTest).
     */
    protected function connectionsToTransact(): array
    {
        return ['mysql', 'central'];
    }

    protected function setUp(): void
    {
        parent::setUp();

        URL::defaults(['centraldomain' => config('tenancy.central_domains')[0] ?? 'localhost']);
        Event::fake([TenantCreated::class]);

        // Create the 'federation' published layout directly (avoids seeder side-effects
        // and ensures the record is visible in the same DB transaction as the test).
        SduiLayout::create([
            'key' => 'federation',
            'name' => 'Federation',
            'description' => 'Test layout',
            'status' => 'published',
            'version' => 1,
        ]);

        $this->actingAs(SuperadminUser::create([
            'name' => 'Sup',
            'email' => 'sup+'.uniqid().'@sdui.test',
            'password' => bcrypt('x'),
            'is_active' => true,
        ]), 'superadmin');
    }

    private function makeTenant(array $attrs = []): Tenant
    {
        $suffix = uniqid();

        return Tenant::create(array_merge([
            'id' => "sdui-{$suffix}",
            'slug' => "sdui-{$suffix}",
            'name' => 'SDUI Test',
            'status' => 'active',
            'admin_email' => "admin-{$suffix}@sdui.test",
            'admin_name' => 'Admin',
        ], $attrs));
    }

    public function test_mounting_loads_sdui_fields_from_platform_settings(): void
    {
        $tenant = $this->makeTenant([
            'platform_settings' => ['sdui' => ['layout_key' => 'federation', 'source' => 'api']],
        ]);

        Livewire::test(TenantDetail::class, ['tenant' => $tenant])
            ->call('switchTab', 'app-layout')
            ->assertSet('sduiLayoutKey', 'federation')
            ->assertSet('sduiSource', 'api');
    }

    public function test_save_app_layout_persists_layout_key_and_source(): void
    {
        $tenant = $this->makeTenant(['platform_settings' => null]);

        Livewire::test(TenantDetail::class, ['tenant' => $tenant])
            ->call('switchTab', 'app-layout')
            ->set('sduiLayoutKey', 'federation')
            ->set('sduiSource', 'api')
            ->call('saveAppLayout')
            ->assertHasNoErrors();

        $fresh = $tenant->fresh();
        $this->assertSame('federation', data_get($fresh->platform_settings, 'sdui.layout_key'));
        $this->assertSame('api', data_get($fresh->platform_settings, 'sdui.source'));
    }

    public function test_save_app_layout_rejects_unknown_layout_key(): void
    {
        $tenant = $this->makeTenant(['platform_settings' => null]);

        Livewire::test(TenantDetail::class, ['tenant' => $tenant])
            ->call('switchTab', 'app-layout')
            ->set('sduiLayoutKey', 'nope')
            ->set('sduiSource', 'asset')
            ->call('saveAppLayout')
            ->assertHasErrors(['sduiLayoutKey']);

        // No DB change — platform_settings should still be null
        $this->assertNull($tenant->fresh()->platform_settings);
    }

    public function test_save_app_layout_rejects_bogus_source(): void
    {
        $tenant = $this->makeTenant(['platform_settings' => null]);

        Livewire::test(TenantDetail::class, ['tenant' => $tenant])
            ->call('switchTab', 'app-layout')
            ->set('sduiLayoutKey', 'federation')
            ->set('sduiSource', 'bogus')
            ->call('saveAppLayout')
            ->assertHasErrors(['sduiSource']);

        // No DB change — platform_settings should still be null
        $this->assertNull($tenant->fresh()->platform_settings);
    }
}
