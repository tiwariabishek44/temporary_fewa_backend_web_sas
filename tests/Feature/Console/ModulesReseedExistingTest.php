<?php

namespace Tests\Feature\Console;

use App\Events\ModuleStateChanged;
use App\Models\Sector;
use App\Models\Tenant;
use App\Models\TenantModule;
use Database\Seeders\ModuleSectorSeeder;
use Database\Seeders\SectorSeeder;
use Illuminate\Support\Facades\Event;
use Stancl\Tenancy\Events\TenantCreated;
use Stancl\Tenancy\Events\TenantDeleted;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class ModulesReseedExistingTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenant;

    protected function setUp(): void
    {
        parent::setUp();

        // Suppress real tenancy DB pipeline; mute the mirror listener which
        // would try to switch into a tenant DB that doesn't exist in tests.
        Event::fake([TenantCreated::class, TenantDeleted::class, ModuleStateChanged::class]);

        $this->seed(SectorSeeder::class);
        $this->seed(ModuleSectorSeeder::class);

        $sector = Sector::where('key', 'cooperative')->firstOrFail();
        $this->tenant = Tenant::create([
            'id' => 'reseed-co', 'name' => 'Reseed Co', 'slug' => 'reseed-co',
            'admin_email' => 'a@b.c', 'admin_name' => 'A',
            'sector_id' => $sector->id, 'status' => 'active',
        ]);
    }

    public function test_installs_default_install_modules_missing_from_pivot(): void
    {
        $this->assertDatabaseMissing('tenant_module', [
            'tenant_id' => $this->tenant->id,
            'module_key' => 'chats',
        ], 'central');

        $this->artisan('modules:reseed-existing', ['--tenant' => $this->tenant->id])
            ->assertExitCode(0);

        $this->assertDatabaseHas('tenant_module', [
            'tenant_id' => $this->tenant->id,
            'module_key' => 'chats',
            'is_installed' => 1,
        ], 'central');
    }

    public function test_records_default_install_false_modules_as_not_installed(): void
    {
        $this->artisan('modules:reseed-existing', ['--tenant' => $this->tenant->id])
            ->assertExitCode(0);

        // press_releases is in cooperative sector but default_install=false
        $this->assertDatabaseHas('tenant_module', [
            'tenant_id' => $this->tenant->id,
            'module_key' => 'press_releases',
            'is_installed' => 0,
        ], 'central');
    }

    public function test_does_not_modify_existing_pivot_rows(): void
    {
        // Admin manually uninstalled 'chats' — reseed must not re-install it.
        TenantModule::create([
            'tenant_id' => $this->tenant->id,
            'module_key' => 'chats',
            'is_installed' => false,
            'uninstalled_at' => now(),
        ]);

        $this->artisan('modules:reseed-existing', ['--tenant' => $this->tenant->id])
            ->assertExitCode(0);

        $this->assertDatabaseHas('tenant_module', [
            'tenant_id' => $this->tenant->id,
            'module_key' => 'chats',
            'is_installed' => 0,
        ], 'central');
    }

    public function test_skips_modules_with_unmet_dependencies(): void
    {
        // certificates requires members. Pre-create a row for members so it's
        // present-but-not-installed → certificates dep is unmet.
        TenantModule::create([
            'tenant_id' => $this->tenant->id,
            'module_key' => 'members',
            'is_installed' => false,
        ]);

        $this->artisan('modules:reseed-existing', ['--tenant' => $this->tenant->id])
            ->assertExitCode(0);

        $this->assertDatabaseMissing('tenant_module', [
            'tenant_id' => $this->tenant->id,
            'module_key' => 'certificates',
        ], 'central');
    }

    public function test_dry_run_writes_nothing(): void
    {
        $this->artisan('modules:reseed-existing', [
            '--tenant' => $this->tenant->id,
            '--dry-run' => true,
        ])->assertExitCode(0);

        $this->assertSame(0, TenantModule::where('tenant_id', $this->tenant->id)->count());
    }

    public function test_running_twice_is_idempotent(): void
    {
        $this->artisan('modules:reseed-existing', ['--tenant' => $this->tenant->id])
            ->assertExitCode(0);
        $countAfterFirst = TenantModule::where('tenant_id', $this->tenant->id)->count();

        $this->artisan('modules:reseed-existing', ['--tenant' => $this->tenant->id])
            ->assertExitCode(0);
        $countAfterSecond = TenantModule::where('tenant_id', $this->tenant->id)->count();

        $this->assertSame($countAfterFirst, $countAfterSecond);
    }

    public function test_unknown_sector_filter_errors_gracefully(): void
    {
        $this->artisan('modules:reseed-existing', ['--sector' => 'no-such-sector'])
            ->expectsOutputToContain('Unknown sector key')
            ->assertExitCode(0);
    }

    public function test_sector_filter_only_processes_matching_tenants(): void
    {
        $other = Sector::where('key', 'tourism')->firstOrFail();
        $tourismTenant = Tenant::create([
            'id' => 'reseed-tour', 'name' => 'Tour Co', 'slug' => 'reseed-tour',
            'admin_email' => 'b@c.d', 'admin_name' => 'B',
            'sector_id' => $other->id, 'status' => 'active',
        ]);

        $this->artisan('modules:reseed-existing', ['--sector' => 'tourism'])
            ->assertExitCode(0);

        $this->assertGreaterThan(0, TenantModule::where('tenant_id', $tourismTenant->id)->count());
        $this->assertSame(0, TenantModule::where('tenant_id', $this->tenant->id)->count());
    }
}
