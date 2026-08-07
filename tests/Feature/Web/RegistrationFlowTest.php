<?php

namespace Tests\Feature\Web;

use App\Http\Middleware\CheckModuleEnabled;
use App\Livewire\Public\RegistrationWizard;
use App\Models\AppSetting;
use App\Models\MembershipType;
use App\Models\User;
use App\Support\Settings\Settings;
use Stancl\Tenancy\Middleware\InitializeTenancyByDomainOrSubdomain;
use Stancl\Tenancy\Middleware\PreventAccessFromCentralDomains;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class RegistrationFlowTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware([
            PreventAccessFromCentralDomains::class,
            InitializeTenancyByDomainOrSubdomain::class,
            CheckModuleEnabled::class,
        ]);
        AppSetting::query()->updateOrCreate(
            ['key' => 'modules.cms_pages'],
            ['value_bool' => true, 'value_string' => null, 'value_int' => null, 'value_json' => null]
        );
        Settings::flushCache();
    }

    public function test_register_page_renders_the_wizard(): void
    {
        MembershipType::factory()->create(['is_active' => true]);

        $this->get('/register')
            ->assertOk()
            ->assertSeeLivewire(RegistrationWizard::class);
    }

    public function test_register_page_loads_livewire_scripts(): void
    {
        // Guards the full-page testing gap: Livewire::test() renders only the
        // fragment and would miss a 500 in the layout or a missing scripts tag.
        MembershipType::factory()->create(['is_active' => true]);

        $this->get('/register')
            ->assertOk()
            ->assertSee('livewire', false); // @livewireScripts marker present
    }

    public function test_authenticated_user_is_redirected_away_from_register(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user, 'web')
            ->get('/register')
            ->assertRedirect(route('dashboard'));
    }

    public function test_submitted_page_renders(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user, 'web')
            ->get(route('register.submitted'))
            ->assertOk()
            ->assertSee(__('registration.submitted.heading'));
    }
}
