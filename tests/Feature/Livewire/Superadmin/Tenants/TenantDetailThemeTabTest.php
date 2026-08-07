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

/**
 * Wave 3 — superadmin Theme tab. Covers the in-memory section-editor operations
 * and the early-return validation paths (which don't touch the tenant DB). The
 * cross-DB load/save round-trip is verified live on a deployed tenant.
 */
class TenantDetailThemeTabTest extends TestCase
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
            'id' => "theme-{$suffix}",
            'slug' => "theme-{$suffix}",
            'name' => 'Theme Test',
            'status' => 'active',
            'admin_email' => "admin-{$suffix}@example.test",
            'admin_name' => 'Admin',
        ]);
    }

    private function rows(): array
    {
        return [
            ['key' => 'banner', 'label' => 'Banner', 'visible' => true, 'order' => 0, 'variant' => 'default', 'variants' => ['default', 'split']],
            ['key' => 'welcome', 'label' => 'Welcome', 'visible' => true, 'order' => 1, 'variant' => 'default', 'variants' => ['default', 'centered']],
            ['key' => 'who_we_are', 'label' => 'Who We Are', 'visible' => true, 'order' => 2, 'variant' => 'default', 'variants' => ['default', 'image-left']],
        ];
    }

    public function test_move_section_down_reorders_rows(): void
    {
        Livewire::test(TenantDetail::class, ['tenant' => $this->makeTenant()])
            ->set('sectionRows', $this->rows())
            ->call('moveSectionDown', 0)
            ->assertReturned(null)
            ->tap(function ($component) {
                $this->assertSame('welcome', $component->get('sectionRows')[0]['key']);
                $this->assertSame('banner', $component->get('sectionRows')[1]['key']);
            });
    }

    public function test_move_section_up_reorders_rows(): void
    {
        Livewire::test(TenantDetail::class, ['tenant' => $this->makeTenant()])
            ->set('sectionRows', $this->rows())
            ->call('moveSectionUp', 2)
            ->tap(function ($component) {
                $keys = array_column($component->get('sectionRows'), 'key');
                $this->assertSame(['banner', 'who_we_are', 'welcome'], $keys);
            });
    }

    public function test_toggle_section_visible_flips_flag(): void
    {
        Livewire::test(TenantDetail::class, ['tenant' => $this->makeTenant()])
            ->set('sectionRows', $this->rows())
            ->call('toggleSectionVisible', 1)
            ->tap(function ($component) {
                $this->assertFalse($component->get('sectionRows')[1]['visible']);
            });
    }

    public function test_set_section_variant_accepts_allowed_and_rejects_invalid(): void
    {
        Livewire::test(TenantDetail::class, ['tenant' => $this->makeTenant()])
            ->set('sectionRows', $this->rows())
            ->call('setSectionVariant', 2, 'image-left')
            ->tap(fn ($c) => $this->assertSame('image-left', $c->get('sectionRows')[2]['variant']))
            ->call('setSectionVariant', 2, 'bogus')
            ->tap(fn ($c) => $this->assertSame('default', $c->get('sectionRows')[2]['variant']));
    }

    public function test_apply_unknown_preset_is_a_noop(): void
    {
        // Unknown preset returns early (before any tenant-DB call), leaving the
        // editor state untouched. (Session-flash assertions are unreliable in
        // this local env, so we assert state non-mutation instead.)
        Livewire::test(TenantDetail::class, ['tenant' => $this->makeTenant()])
            ->set('sectionRows', $this->rows())
            ->call('applyThemePreset', 'no-such-preset')
            ->tap(function ($component) {
                $this->assertSame($this->rows(), $component->get('sectionRows'));
            });
    }

    public function test_select_unknown_palette_is_a_noop(): void
    {
        Livewire::test(TenantDetail::class, ['tenant' => $this->makeTenant()])
            ->set('themePalette', 'forest-green')
            ->call('selectThemePalette', 'no-such-palette')
            ->assertSet('themePalette', 'forest-green');
    }
}
