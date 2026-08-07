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
 * Superadmin Theme tab → Display Config: the navbar CTA-hidden + business-hours
 * controls.
 *
 * Scope of THIS test: the validation gate and in-memory normalization of
 * saveBusinessHours(), plus the toggle methods' early-return-on-failure
 * behaviour. The cross-DB ThemeSetting WRITE (run inside $tenant->run()) cannot
 * execute locally — Tenant::create() in tests does NOT provision the per-tenant
 * database that $tenant->run() switches to (it throws "Unknown database
 * tenant<id>"), so the methods hit their catch block and flash theme_error.
 * This mirrors the existing TenantDetailThemeTabTest, which likewise verifies
 * only the no-tenant-DB paths and defers the round-trip to a deployed tenant.
 *
 * The public-side READ path (the slot mode + label rendering that the stored
 * values drive) is covered without tenant provisioning by
 * Tests\Feature\PublicSite\NavbarActionsTest, which writes ThemeSetting rows to
 * the default connection and asserts the rendered NavbarActions component.
 */
class TenantDetailDisplayConfigTest extends TestCase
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
            'id' => "navhours-{$suffix}",
            'slug' => "navhours-{$suffix}",
            'name' => 'Nav Hours Test',
            'status' => 'active',
            'admin_email' => "admin-{$suffix}@example.test",
            'admin_name' => 'Admin',
        ]);
    }

    public function test_save_business_hours_validates_time_format_and_day_subset(): void
    {
        // Invalid open time + unknown day key are both rejected before any
        // tenant-DB write is attempted.
        Livewire::test(TenantDetail::class, ['tenant' => $this->makeTenant()])
            ->set('businessHoursOpen', '25:99')
            ->set('businessHoursClose', 'not-a-time')
            ->set('businessHoursDays', ['funday'])
            ->call('saveBusinessHours')
            ->assertHasErrors([
                'businessHoursOpen' => 'date_format',
                'businessHoursClose' => 'date_format',
                'businessHoursDays.0',
            ]);
    }

    public function test_save_business_hours_accepts_valid_input_and_canonicalises_day_order(): void
    {
        // Valid H:i times + a shuffled day list. Validation passes; the day list
        // is normalised to fixed Sun → Sat order and reflected back into the
        // bound prop BEFORE the tenant-DB write (which is a no-op locally).
        Livewire::test(TenantDetail::class, ['tenant' => $this->makeTenant()])
            ->set('businessHoursOpen', '09:00')
            ->set('businessHoursClose', '17:00')
            ->set('businessHoursDays', ['fri', 'sun', 'mon', 'fri'])
            ->call('saveBusinessHours')
            ->assertHasNoErrors()
            ->assertSet('businessHoursDays', ['sun', 'mon', 'fri']);
    }

    public function test_save_business_hours_allows_blank_fields(): void
    {
        Livewire::test(TenantDetail::class, ['tenant' => $this->makeTenant()])
            ->set('businessHoursOpen', '')
            ->set('businessHoursClose', '')
            ->set('businessHoursDays', [])
            ->call('saveBusinessHours')
            ->assertHasNoErrors()
            ->assertSet('businessHoursDays', []);
    }

    public function test_toggle_cta_hidden_is_safe_when_tenant_db_is_unreachable(): void
    {
        // Without a provisioned tenant DB the write throws and the method
        // early-returns: the prop is NOT flipped (no uncaught exception, no
        // partial state). Session-flash assertions are unreliable in this local
        // env (see TenantDetailThemeTabTest), so we assert state non-mutation.
        Livewire::test(TenantDetail::class, ['tenant' => $this->makeTenant()])
            ->assertSet('ctaButtonsHidden', false)
            ->call('toggleCtaHidden')
            ->assertHasNoErrors()
            ->assertSet('ctaButtonsHidden', false);
    }

    public function test_toggle_business_hours_enabled_is_safe_when_tenant_db_is_unreachable(): void
    {
        Livewire::test(TenantDetail::class, ['tenant' => $this->makeTenant()])
            ->assertSet('businessHoursEnabled', false)
            ->call('toggleBusinessHoursEnabled')
            ->assertHasNoErrors()
            ->assertSet('businessHoursEnabled', false);
    }

    public function test_load_menu_pane_payload_carries_navbar_actions_state(): void
    {
        // Regression guard for the preview wiring (FIX 1): loadMenuPane() must
        // pre-resolve the navbar-actions slot state INSIDE $tenant->run() and
        // expose it as $menuPreviewData['navbarActions'] so the preview partials
        // reflect tenant settings (Theme::get() at Blade-render time would hit
        // the central cache on the superadmin domain). The cross-DB read can't
        // reach a provisioned tenant DB locally, so the resolved VALUE is the
        // central default (mode 'cta'); we assert the key + shape are present,
        // which is what guards against the wiring being dropped. The value→state
        // mapping itself is covered by NavbarActionsTest::resolveState tests.
        $payload = Livewire::test(TenantDetail::class, ['tenant' => $this->makeTenant()])
            ->call('loadMenuPane')
            ->get('menuPreviewData');

        $this->assertArrayHasKey('navbarActions', $payload);
        $this->assertArrayHasKey('mode', $payload['navbarActions']);
        $this->assertArrayHasKey('hoursLabel', $payload['navbarActions']);
        $this->assertArrayHasKey('daysLabel', $payload['navbarActions']);
        $this->assertContains($payload['navbarActions']['mode'], ['hours', 'cta', 'none']);
    }
}
