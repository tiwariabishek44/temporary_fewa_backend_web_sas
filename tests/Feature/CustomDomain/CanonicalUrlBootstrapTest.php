<?php

declare(strict_types=1);

namespace Tests\Feature\CustomDomain;

use App\Models\Domain;
use Illuminate\Support\Facades\Event;
use Stancl\Tenancy\Events\TenantCreated;
use Stancl\Tenancy\Events\TenantDeleted;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\Feature\Tenancy\CreatesTenant;
use Tests\TestCase;

/**
 * When a tenant with a verified + ssl-active custom primary domain is
 * bootstrapped, app.url, the forced root URL and the tenant asset disk URL must
 * all resolve on the CUSTOM host — not the subdomain. This makes generated
 * links, og:url and uploaded-asset URLs consistent on the canonical host
 * (covers Part D canonical + Part E asset paths).
 */
class CanonicalUrlBootstrapTest extends TestCase
{
    use CreatesTenant;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Event::fake([TenantCreated::class, TenantDeleted::class]);
        config(['app.domain' => 'oms.saas']);
    }

    public function test_custom_primary_domain_drives_app_url_and_asset_disk(): void
    {
        $tenant = $this->createTestTenant('canonurl');
        Domain::create([
            'tenant_id' => $tenant->id,
            'domain' => 'club.example.org',
            'is_primary' => true,
            'is_verified' => true,
            'verified_at' => now(),
            'ssl_status' => 'active',
        ]);

        try {
            tenancy()->initialize($tenant);

            $this->assertSame('http://club.example.org', config('app.url'));
            $this->assertSame('http://club.example.org/tenancy/assets', config('filesystems.disks.public.url'));
        } finally {
            tenancy()->end();
        }
    }

    public function test_subdomain_primary_is_suffixed_with_base_domain(): void
    {
        $tenant = $this->createTestTenant('suburl');
        Domain::create([
            'tenant_id' => $tenant->id,
            'domain' => 'suburl',
            'is_primary' => true,
            'is_verified' => true,
            'ssl_status' => 'active',
        ]);

        try {
            tenancy()->initialize($tenant);

            $this->assertSame('http://suburl.oms.saas', config('app.url'));
            $this->assertSame('http://suburl.oms.saas/tenancy/assets', config('filesystems.disks.public.url'));
        } finally {
            tenancy()->end();
        }
    }
}
