<?php

namespace Tests\Feature\IdCards;

use App\Jobs\IdCards\RenderIdCardJob;
use App\Models\Tenant;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Stancl\Tenancy\Contracts\Tenant as TenantContract;
use Tests\TestCase;

/**
 * Two workers must never render the SAME issue at once.
 *
 * `renders` runs with numprocs = 2 (docker/php/supervisord.conf), and a bulk
 * regenerate now collapses N selected rows of one member onto ONE issue id — each
 * call still dispatching its own job. Two concurrent finalize() runs on one issue
 * write the same paths and swap the same File rows: worker B deletes the blob +
 * File row worker A just wrote, the nullOnDelete FK nulls A's file_id, and the
 * member is stuck on "preparing" or served a broken image.
 */
class RenderIdCardJobOverlapTest extends TestCase
{
    public function test_job_carries_a_without_overlapping_middleware(): void
    {
        $middleware = (new RenderIdCardJob(42))->middleware();

        $this->assertCount(1, $middleware);
        $this->assertInstanceOf(WithoutOverlapping::class, $middleware[0]);

        // A blocked job is released (not dropped), and the lock cannot outlive a
        // dead worker: expiresAfter > the job's 60s timeout.
        $this->assertSame(15, $middleware[0]->releaseAfter);
        $this->assertSame(120, $middleware[0]->expiresAfter);
        $this->assertGreaterThan((new RenderIdCardJob(42))->timeout, $middleware[0]->expiresAfter);
    }

    public function test_lock_key_is_scoped_to_the_issue(): void
    {
        $this->assertSame('idcard-render:central:42', (new RenderIdCardJob(42))->lockKey());
        $this->assertNotSame(
            (new RenderIdCardJob(42))->lockKey(),
            (new RenderIdCardJob(43))->lockKey(),
        );
    }

    /**
     * CacheTenancyBootstrapper is DISABLED (config/tenancy.php), so the lock store
     * is shared across tenants: a bare issue id would let tenant A's render block
     * tenant B's unrelated card (WithoutOverlapping only namespaces by job class).
     */
    public function test_lock_key_is_tenant_scoped(): void
    {
        $central = (new RenderIdCardJob(42))->lockKey();

        $acme = $this->withFakeTenant('acme', fn () => (new RenderIdCardJob(42))->lockKey());
        $globex = $this->withFakeTenant('globex', fn () => (new RenderIdCardJob(42))->lockKey());

        $this->assertSame('idcard-render:acme:42', $acme);
        $this->assertSame('idcard-render:globex:42', $globex);
        $this->assertNotSame($acme, $globex);
        $this->assertNotSame($central, $acme);
    }

    /**
     * Pretend tenancy is initialized WITHOUT touching a tenant database: the lock
     * key only reads the tenant key.
     */
    private function withFakeTenant(string $key, callable $callback): mixed
    {
        $tenant = new Tenant;
        $tenant->id = $key;

        $tenancy = tenancy();
        $previousTenant = $tenancy->tenant;
        $previousInitialized = $tenancy->initialized;

        $tenancy->tenant = $tenant;
        $tenancy->initialized = true;
        app()->instance(TenantContract::class, $tenant);

        try {
            return $callback();
        } finally {
            $tenancy->tenant = $previousTenant;
            $tenancy->initialized = $previousInitialized;
            app()->forgetInstance(TenantContract::class);
        }
    }
}
