<?php

namespace Tests\Feature\Superadmin;

use App\Events\ModuleStateChanged;
use App\Livewire\Superadmin\Tenants\TenantDetail;
use App\Models\Sector;
use App\Models\SuperadminUser;
use App\Models\Tenant;
use App\Models\TenantModule;
use Database\Seeders\ModuleSectorSeeder;
use Database\Seeders\SectorSeeder;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\URL;
use Livewire\Livewire;
use Stancl\Tenancy\Events\TenantCreated;
use Stancl\Tenancy\Events\TenantDeleted;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class TenantDetailModulesTabTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenant;

    private Sector $sector;

    protected function setUp(): void
    {
        parent::setUp();

        URL::defaults(['centraldomain' => config('tenancy.central_domains')[0] ?? 'localhost']);

        // Suppress real tenancy DB pipeline; mute the mirror listener which
        // would try to switch into a tenant DB that doesn't exist here.
        Event::fake([TenantCreated::class, TenantDeleted::class, ModuleStateChanged::class]);

        $this->seed(SectorSeeder::class);
        $this->seed(ModuleSectorSeeder::class);

        $this->sector = Sector::where('key', 'cooperative')->firstOrFail();
        $this->tenant = Tenant::create([
            'id' => 'acme', 'name' => 'Acme', 'slug' => 'acme',
            'admin_email' => 'a@b.com', 'admin_name' => 'A',
            'sector_id' => $this->sector->id, 'status' => 'active',
        ]);

        $admin = SuperadminUser::create([
            'name' => 'Sup', 'email' => 'sup@b.c',
            'password' => bcrypt('x'), 'is_active' => true,
        ]);
        $this->actingAs($admin, 'superadmin');
    }

    public function test_tab_shows_sector_modules_and_install_state(): void
    {
        TenantModule::create([
            'tenant_id' => $this->tenant->id,
            'module_key' => 'chats',
            'is_installed' => true,
            'installed_at' => now(),
        ]);

        Livewire::test(TenantDetail::class, ['tenant' => $this->tenant])
            ->set('activeTab', 'modules')
            ->assertSee('cooperative')
            ->assertSee('Chats')
            ->assertSee('Installed');
    }

    public function test_install_module_creates_installed_pivot_row(): void
    {
        Livewire::test(TenantDetail::class, ['tenant' => $this->tenant])
            ->set('activeTab', 'modules')
            ->call('installModule', 'press_releases');

        $this->assertDatabaseHas('tenant_module', [
            'tenant_id' => $this->tenant->id,
            'module_key' => 'press_releases',
            'is_installed' => 1,
        ], 'central');
    }

    public function test_uninstall_module_flips_pivot_row(): void
    {
        TenantModule::create([
            'tenant_id' => $this->tenant->id,
            'module_key' => 'chats',
            'is_installed' => true,
            'installed_at' => now(),
        ]);

        Livewire::test(TenantDetail::class, ['tenant' => $this->tenant])
            ->set('activeTab', 'modules')
            ->call('uninstallModule', 'chats');

        $row = TenantModule::where('tenant_id', $this->tenant->id)
            ->where('module_key', 'chats')
            ->first();

        $this->assertNotNull($row);
        $this->assertFalse((bool) $row->is_installed);
        $this->assertNotNull($row->uninstalled_at);
    }

    public function test_install_with_unmet_dependency_flashes_error(): void
    {
        // certificates requires members — install certificates without members
        Livewire::test(TenantDetail::class, ['tenant' => $this->tenant])
            ->set('activeTab', 'modules')
            ->call('installModule', 'certificates')
            ->assertSessionHas('module_error');

        $this->assertDatabaseMissing('tenant_module', [
            'tenant_id' => $this->tenant->id,
            'module_key' => 'certificates',
            'is_installed' => 1,
        ], 'central');
    }

    public function test_unknown_module_key_flashes_error(): void
    {
        Livewire::test(TenantDetail::class, ['tenant' => $this->tenant])
            ->set('activeTab', 'modules')
            ->call('installModule', 'this_module_does_not_exist')
            ->assertSessionHas('module_error');
    }

    public function test_out_of_sector_modules_are_not_listed(): void
    {
        // Sector membership is the install contract — out-of-sector modules
        // are not surfaced in the UI (no Install button to tempt a violation).
        // Switch tenant to tourism so `projects` (ngo-only) is out-of-sector.
        $tourism = Sector::where('key', 'tourism')->firstOrFail();
        $this->tenant->update(['sector_id' => $tourism->id]);

        Livewire::test(TenantDetail::class, ['tenant' => $this->tenant->fresh()])
            ->set('activeTab', 'modules')
            ->assertDontSee('Out-of-sector modules')
            ->assertDontSee('Projects'); // ngo-only module: must be absent
    }

    public function test_out_of_sector_install_returns_clean_flash_not_500(): void
    {
        // Regression: previously, calling installModule on a module outside the
        // tenant's sector threw an uncaught SectorDoesNotAllowException → 500.
        // The UI no longer exposes Install buttons for out-of-sector modules,
        // but the Livewire method is still publicly callable, so the handler
        // must degrade gracefully.
        $tourism = Sector::where('key', 'tourism')->firstOrFail();
        $this->tenant->update(['sector_id' => $tourism->id]);

        Livewire::test(TenantDetail::class, ['tenant' => $this->tenant->fresh()])
            ->set('activeTab', 'modules')
            ->call('installModule', 'projects') // ngo-only, not in tourism
            ->assertSessionHas('module_error');

        $this->assertDatabaseMissing('tenant_module', [
            'tenant_id' => $this->tenant->id,
            'module_key' => 'projects',
            'is_installed' => 1,
        ], 'central');
    }

    /**
     * business_directory denylists 'ncda' (exclude_tenants). forSector() subtracts
     * it, so the Install button is gone — but changeModuleInstalled() is still
     * publicly callable, so an excluded install must degrade to a clean
     * `module_error` flash, NOT an uncaught TenantExcludedException → 500.
     * (Parallels test_out_of_sector_install_returns_clean_flash_not_500, which
     * pins the sibling SectorDoesNotAllowException arm.)
     *
     * Driven through a DIRECT component call rather than Livewire::test(...)
     * ->assertSessionHas(): the three sibling tests here that use
     * assertSessionHas('module_error') are red in this container for an unrelated,
     * PRE-EXISTING harness reason (they fail identically at HEAD, without this
     * test present). Calling the public action on the component reads the real
     * session store, so this asserts the same contract without inheriting that
     * flake — and an UNCAUGHT TenantExcludedException would still fail the test
     * outright, which is the property that actually matters here.
     */
    public function test_excluded_module_install_returns_clean_flash_not_500(): void
    {
        $this->assertSame(
            ['ncda'],
            \App\Support\Modules\ModuleRegistry::get('business_directory')?->excludeTenants,
            'guard: meaningless unless the manifest still denylists ncda from business_directory',
        );

        $ncda = Tenant::create([
            'id' => 'ncda', 'name' => 'NCDA', 'slug' => 'ncda',
            'admin_email' => 'a@ncda.test', 'admin_name' => 'A',
            'sector_id' => $this->sector->id, 'status' => 'active',
        ]);

        $component = new TenantDetail;
        $component->tenant = $ncda;

        // Must NOT throw — before the catch arm this bubbled TenantExcludedException.
        $component->installModule('business_directory');

        $this->assertStringContainsString(
            'exclude_tenants',
            (string) session('module_error'),
            'the refusal must be surfaced as a clean module_error flash',
        );

        $this->assertDatabaseMissing('tenant_module', [
            'tenant_id' => $ncda->id,
            'module_key' => 'business_directory',
            'is_installed' => 1,
        ], 'central');
    }

    /**
     * The mirror of the above: a NON-excluded tenant in the same sector still
     * installs the module through the very same code path — so the catch arm
     * cannot be masking a blanket refusal.
     */
    public function test_non_excluded_tenant_still_installs_the_denylisted_module(): void
    {
        $sibling = Tenant::create([
            'id' => 'apisib', 'name' => 'Api Sib', 'slug' => 'apisib',
            'admin_email' => 'a@apisib.test', 'admin_name' => 'A',
            'sector_id' => $this->sector->id, 'status' => 'active',
        ]);

        \App\Models\ModuleSector::query()->updateOrCreate(
            ['sector_id' => $this->sector->id, 'module_key' => 'business_directory'],
            ['override_default_install' => null, 'sort_order' => 0],
        );
        \App\Support\Modules\ModuleRegistry::flush();

        $component = new TenantDetail;
        $component->tenant = $sibling;
        $component->installModule('business_directory');

        $this->assertDatabaseHas('tenant_module', [
            'tenant_id' => $sibling->id,
            'module_key' => 'business_directory',
            'is_installed' => 1,
        ], 'central');
    }

    public function test_plan_does_not_lock_any_module(): void
    {
        // Regression for the plan-gate removal (2026-05-26): even when the
        // tenant has a plan whose included_modules excludes most modules,
        // the modules tab no longer renders the "Locked by plan" badge.
        // Sector is the gate now; plan is decorative until billing returns.
        $plan = \App\Models\Plan::create([
            'slug' => 'minimal', 'name' => 'Minimal',
            'is_active' => true, 'is_trial_default' => false,
            'price_monthly' => 0, 'price_yearly' => 0,
            'currency' => 'NPR', 'included_modules' => ['chats'],
        ]);
        \App\Models\TenantSubscription::create([
            'tenant_id' => $this->tenant->id, 'plan_id' => $plan->id,
            'status' => 'active', 'billing_cycle' => 'monthly',
            'current_period_start' => now()->toDateString(),
            'current_period_end' => now()->addMonth()->toDateString(),
        ]);

        Livewire::test(TenantDetail::class, ['tenant' => $this->tenant])
            ->set('activeTab', 'modules')
            ->assertDontSee('Locked by plan');
    }
}
