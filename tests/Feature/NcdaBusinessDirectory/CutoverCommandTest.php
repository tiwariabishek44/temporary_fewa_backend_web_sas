<?php

namespace Tests\Feature\NcdaBusinessDirectory;

use App\Events\ModuleStateChanged;
use App\Models\Tenant;
use App\Models\TenantModule;
use App\Support\Modules\ModuleRegistry;
use Illuminate\Support\Facades\Event;
use Stancl\Tenancy\Events\TenantCreated;
use Stancl\Tenancy\Events\TenantDeleted;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\Feature\Tenancy\CreatesTenant;
use Tests\TestCase;

class CutoverCommandTest extends TestCase
{
    use CreatesTenant, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // ModuleStateChanged is faked so the cutover command's setInstalled()
        // calls don't fire MirrorModuleStateToTenant, whose $tenant->run()
        // reconnects the tenant DB and COMMITS app_settings.modules.* rows
        // outside RefreshDatabase's transaction — leaking module state into every
        // later test that reads Settings::isModuleEnabled() (same reason
        // ModuleEnableForTenantCommandTest fakes it). The command's contract here
        // is the central tenant_module writes, which happen before the event.
        Event::fake([TenantCreated::class, TenantDeleted::class, ModuleStateChanged::class]);
        ModuleRegistry::flush();
    }

    public function test_enable_fork_installs_module(): void
    {
        $this->createTestTenant('ncda');

        $this->artisan('ncda:business-directory:cutover', ['--tenant' => 'ncda', '--enable-fork' => true])->assertExitCode(0);

        $tenant = Tenant::where('slug', 'ncda')->first();
        $this->assertDatabaseHas('tenant_module', [
            'tenant_id' => $tenant->id,
            'module_key' => 'ncda_business_directory',
            'is_installed' => true,
        ]);
    }

    public function test_disable_generic_uninstalls_module(): void
    {
        $tenant = $this->createTestTenant('ncda');

        // Seed the leftover generic-directory install row DIRECTLY. NCDA is now
        // on business_directory's `exclude_tenants` denylist, so setInstalled(
        // ncda, business_directory, true) correctly THROWS TenantExcludedException
        // — the module can never be (re)installed for NCDA. But a row predating
        // the denylist still exists in prod, and clearing it is exactly what the
        // cutover's --disable-generic does; uninstall is never blocked. Writing
        // the row straight to the pivot reproduces that pre-existing state without
        // going through the (now-refused) install path.
        TenantModule::create([
            'tenant_id' => $tenant->id,
            'module_key' => 'business_directory',
            'is_installed' => true,
        ]);

        $this->artisan('ncda:business-directory:cutover', ['--tenant' => 'ncda', '--disable-generic' => true])->assertExitCode(0);

        $this->assertDatabaseHas('tenant_module', [
            'tenant_id' => $tenant->id,
            'module_key' => 'business_directory',
            'is_installed' => false,
        ]);
    }

    public function test_both_flags_together(): void
    {
        $tenant = $this->createTestTenant('ncda');

        // Seed the leftover generic row directly — NCDA can no longer install
        // business_directory (exclude_tenants denylist), but the cutover must
        // still be able to flip a pre-existing row off. See the note in
        // test_disable_generic_uninstalls_module.
        TenantModule::create([
            'tenant_id' => $tenant->id,
            'module_key' => 'business_directory',
            'is_installed' => true,
        ]);

        $this->artisan('ncda:business-directory:cutover', [
            '--tenant' => 'ncda',
            '--enable-fork' => true,
            '--disable-generic' => true,
        ])->assertExitCode(0);

        $this->assertDatabaseHas('tenant_module', [
            'tenant_id' => $tenant->id,
            'module_key' => 'ncda_business_directory',
            'is_installed' => true,
        ]);
        $this->assertDatabaseHas('tenant_module', [
            'tenant_id' => $tenant->id,
            'module_key' => 'business_directory',
            'is_installed' => false,
        ]);
    }

    public function test_no_flags_is_a_noop_failure(): void
    {
        $this->createTestTenant('ncda');

        $this->artisan('ncda:business-directory:cutover', ['--tenant' => 'ncda'])->assertExitCode(1);
    }

    public function test_refuses_non_ncda_tenant(): void
    {
        $this->createTestTenant('othertenant');

        $this->artisan('ncda:business-directory:cutover', ['--tenant' => 'othertenant', '--enable-fork' => true])->assertExitCode(1);
    }
}
