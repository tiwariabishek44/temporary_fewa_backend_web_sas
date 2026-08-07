<?php

namespace Tests\Unit\Support\Cache;

use App\Models\Tenant;
use App\Support\Cache\TenantCache;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;
use Stancl\Tenancy\Events\TenantCreated;
use Stancl\Tenancy\Events\TenantDeleted;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\Feature\Tenancy\CreatesTenant;
use Tests\TestCase;

/**
 * Verifies the canonical tenant-prefix pattern used by every cache call
 * site that shares the Redis backend (CacheTenancyBootstrapper is
 * intentionally disabled). Without this prefix, two tenants writing the
 * same bare key would read each other's payloads — the cross-tenant
 * leak class behind PR #42 (2026-05-14 incident).
 */
class TenantCacheTest extends TestCase
{
    use CreatesTenant;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Event::fake([TenantCreated::class, TenantDeleted::class]);
        Cache::flush();
    }

    public function test_key_prefixes_with_central_outside_tenant_context(): void
    {
        $this->assertFalse(tenancy()->initialized);

        $this->assertSame('central:my_key', TenantCache::key('my_key'));
    }

    public function test_key_prefixes_with_tenant_id_inside_tenant_context(): void
    {
        $tenant = $this->createTestTenant('alpha');

        try {
            tenancy()->initialize($tenant);

            $this->assertSame('tenant:alpha:my_key', TenantCache::key('my_key'));
        } finally {
            tenancy()->end();
        }
    }

    public function test_remember_isolates_values_between_tenants(): void
    {
        $alpha = $this->createTestTenant('alpha');
        $bravo = $this->createTestTenant('bravo');

        try {
            // Tenant alpha writes 'A' under 'shared_key'.
            tenancy()->initialize($alpha);
            $alphaValue = TenantCache::remember('shared_key', 60, fn () => 'A');
            $this->assertSame('A', $alphaValue);
            tenancy()->end();

            // Tenant bravo reads the same logical key — must miss, not
            // see tenant alpha's 'A'.
            tenancy()->initialize($bravo);
            $bravoValue = TenantCache::remember('shared_key', 60, fn () => 'B');
            $this->assertSame(
                'B',
                $bravoValue,
                'Tenant bravo read tenant alpha\'s cached value — TenantCache is leaking across tenants.'
            );
        } finally {
            tenancy()->end();
        }
    }

    public function test_forget_only_affects_current_tenant(): void
    {
        $alpha = $this->createTestTenant('alpha');
        $bravo = $this->createTestTenant('bravo');

        try {
            tenancy()->initialize($alpha);
            TenantCache::put('drop_me', 'alpha-value', 60);
            tenancy()->end();

            tenancy()->initialize($bravo);
            TenantCache::put('drop_me', 'bravo-value', 60);
            TenantCache::forget('drop_me');
            tenancy()->end();

            tenancy()->initialize($alpha);
            $this->assertSame(
                'alpha-value',
                TenantCache::get('drop_me'),
                'Tenant bravo\'s forget() also dropped tenant alpha\'s key — forget is not scoped.'
            );
        } finally {
            tenancy()->end();
        }
    }
}
