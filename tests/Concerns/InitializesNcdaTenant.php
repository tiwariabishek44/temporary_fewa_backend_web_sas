<?php

namespace Tests\Concerns;

use Illuminate\Support\Facades\Event;
use Stancl\Tenancy\Events\TenantCreated;
use Stancl\Tenancy\Events\TenantDeleted;
use Tests\Feature\Tenancy\CreatesTenant;

/**
 * Bind an initialized `ncda`-slug tenant for tests that exercise a
 * TENANT-LOCKED module (`only_tenants` in config/modules.php — today
 * `ncda_business_directory`, `availability_networks` and `medicines`).
 *
 * Why it is needed: Settings::isModuleEnabled() returns FALSE for a locked
 * module in central context (no tenant ⇒ no allowlist match), so ANY HTTP test
 * whose route carries `module:<locked key>` gets 403/404 unless a real,
 * allowlisted tenant is bound. Tests that only drive Livewire components or
 * services are unaffected — the gate lives in route middleware.
 *
 * Why not just `tenancy()->initialize()` (the NcdaBusinessDirectoryApiTest
 * pattern): DatabaseTenancyBootstrapper reconnects the `mysql` connection on
 * initialize, which drops it out of RefreshDatabase's transaction — rows then
 * survive across test methods and count assertions drift (that suite works
 * around it by deleting its tables in setUp). Emptying `tenancy.bootstrappers`
 * first keeps the connection (and therefore the per-test transaction) exactly
 * as the suite already had it, while still making `tenant()->slug === 'ncda'`
 * true, which is all the module gate reads.
 */
trait InitializesNcdaTenant
{
    use CreatesTenant;

    protected function initializeNcdaTenant(string $slug = 'ncda'): void
    {
        Event::fake([TenantCreated::class, TenantDeleted::class]);

        // No bootstrappers => no DB switch/reconnect; the tenant is bound for
        // tenant()/Settings only. The test DB is already the tenant DB.
        config(['tenancy.bootstrappers' => []]);

        tenancy()->initialize($this->createTestTenant($slug));
    }

    protected function tearDown(): void
    {
        if (tenancy()->initialized) {
            tenancy()->end();
        }

        parent::tearDown();
    }
}
