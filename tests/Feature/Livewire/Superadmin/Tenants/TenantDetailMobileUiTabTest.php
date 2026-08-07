<?php

namespace Tests\Feature\Livewire\Superadmin\Tenants;

use App\Livewire\Superadmin\Tenants\TenantDetail;
use App\Models\SuperadminUser;
use App\Models\Tenant;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\URL;
use Livewire\Livewire;
use Stancl\Tenancy\Events\TenantCreated;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class TenantDetailMobileUiTabTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Pin the transacted connections to explicit names. The default `null`
     * resolves to the live default connection at teardown time, which the
     * TenantDetail render() flips to `tenant` via getTenantStatsProperty().
     * That tenant DB does not exist in tests, so teardown PDOs out.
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

        $admin = SuperadminUser::create([
            'name' => 'Sup',
            'email' => 'sup+'.uniqid().'@fewaoms.test',
            'password' => bcrypt('x'),
            'is_active' => true,
        ]);
        $this->actingAs($admin, 'superadmin');
    }

    private function makeTenant(array $attrs = []): Tenant
    {
        $suffix = uniqid();

        return Tenant::create(array_merge([
            'id' => "ui-tab-{$suffix}",
            'slug' => "ui-tab-{$suffix}",
            'name' => 'UI Tab Test',
            'status' => 'active',
            'admin_email' => "admin-{$suffix}@example.test",
            'admin_name' => 'Admin',
        ], $attrs));
    }

    /** @test */
    public function it_mounts_with_current_variant(): void
    {
        $tenant = $this->makeTenant([
            'platform_settings' => ['ui' => ['renewal_card_variant' => 'stat_tiles']],
        ]);

        Livewire::test(TenantDetail::class, ['tenant' => $tenant])
            ->call('switchTab', 'mobile-ui')
            ->assertSet('renewalCardVariant', 'stat_tiles');
    }

    /** @test */
    public function it_defaults_to_progress_bar_when_unset(): void
    {
        $tenant = $this->makeTenant(['platform_settings' => null]);

        Livewire::test(TenantDetail::class, ['tenant' => $tenant])
            ->call('switchTab', 'mobile-ui')
            ->assertSet('renewalCardVariant', 'progress_bar');
    }

    /** @test */
    public function it_persists_a_valid_variant_choice(): void
    {
        $tenant = $this->makeTenant(['platform_settings' => null]);

        Livewire::test(TenantDetail::class, ['tenant' => $tenant])
            ->call('switchTab', 'mobile-ui')
            ->set('renewalCardVariant', 'premium_dark')
            ->call('saveMobileUi');

        $fresh = $tenant->fresh();
        $this->assertSame('premium_dark', $fresh->platform_settings['ui']['renewal_card_variant']);
        $this->assertSame(Tenant::PLATFORM_UI_SCHEMA_VERSION, $fresh->platform_settings['schema_version']);
    }

    /** @test */
    public function it_rejects_an_invalid_variant_choice(): void
    {
        $tenant = $this->makeTenant();

        Livewire::test(TenantDetail::class, ['tenant' => $tenant])
            ->call('switchTab', 'mobile-ui')
            ->set('renewalCardVariant', 'bogus')
            ->call('saveMobileUi')
            ->assertHasErrors(['renewalCardVariant']);
    }
}
