<?php

namespace Tests\Feature\Livewire\Superadmin\Tenants;

use App\Livewire\Superadmin\Tenants\TenantColors;
use App\Models\SuperadminUser;
use App\Models\Tenant;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\URL;
use Livewire\Livewire;
use Stancl\Tenancy\Events\TenantCreated;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class TenantColorsTest extends TestCase
{
    use RefreshDatabase;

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

    private function makeTenant(): Tenant
    {
        $suffix = uniqid();

        return Tenant::create([
            'id' => "colors-{$suffix}",
            'slug' => "colors-{$suffix}",
            'name' => 'Colors Test',
            'status' => 'active',
            'admin_email' => "admin-{$suffix}@example.test",
            'admin_name' => 'Admin',
        ]);
    }

    private function rows(): array
    {
        return [
            ['key' => 'banner', 'label' => 'Banner', 'visible' => true, 'order' => 0, 'variant' => 'default', 'variants' => ['default'], 'color_scheme' => 'inherit', 'colors' => []],
            ['key' => 'welcome', 'label' => 'Welcome', 'visible' => true, 'order' => 1, 'variant' => 'default', 'variants' => ['default'], 'color_scheme' => 'inherit', 'colors' => []],
        ];
    }

    public function test_set_token_stores_valid_override_and_ignores_invalid(): void
    {
        Livewire::test(TenantColors::class, ['tenant' => $this->makeTenant()])
            ->call('setToken', 'primary', '#123456')
            ->assertSet('overrides.primary', '#123456')
            ->call('setToken', 'primary', 'not-a-hex')
            ->assertSet('overrides.primary', '#123456')          // unchanged
            ->call('setToken', 'success', '#000000')             // disallowed token
            ->tap(fn ($c) => $this->assertArrayNotHasKey('success', $c->get('overrides')));
    }

    public function test_reset_token_and_reset_all(): void
    {
        Livewire::test(TenantColors::class, ['tenant' => $this->makeTenant()])
            ->set('overrides', ['primary' => '#111111', 'accent' => '#222222'])
            ->call('resetToken', 'primary')
            ->tap(fn ($c) => $this->assertArrayNotHasKey('primary', $c->get('overrides')))
            ->call('resetAllOverrides')
            ->assertSet('overrides', []);
    }

    public function test_set_section_scheme_clears_custom_colors_for_non_custom(): void
    {
        Livewire::test(TenantColors::class, ['tenant' => $this->makeTenant()])
            ->set('sectionRows', $this->rows())
            ->call('setSectionColor', 0, 'background', '#0F172A')   // flips to custom
            ->tap(fn ($c) => $this->assertSame('custom', $c->get('sectionRows')[0]['color_scheme']))
            ->tap(fn ($c) => $this->assertSame(['background' => '#0F172A'], $c->get('sectionRows')[0]['colors']))
            ->call('setSectionScheme', 0, 'brand')                 // non-custom clears colors
            ->tap(fn ($c) => $this->assertSame('brand', $c->get('sectionRows')[0]['color_scheme']))
            ->tap(fn ($c) => $this->assertSame([], $c->get('sectionRows')[0]['colors']));
    }

    public function test_select_unknown_base_palette_is_a_noop(): void
    {
        Livewire::test(TenantColors::class, ['tenant' => $this->makeTenant()])
            ->set('basePalette', 'ocean-blue')
            ->call('selectBasePalette', 'no-such-palette')
            ->assertSet('basePalette', 'ocean-blue');
    }
}
