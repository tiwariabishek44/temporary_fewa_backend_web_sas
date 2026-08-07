<?php

declare(strict_types=1);

namespace Tests\Feature\CustomDomain;

use App\Models\Domain;
use App\Models\Tenant;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * Proves the RedirectToCanonicalDomain middleware — wired into the global `web`
 * group in bootstrap/app.php — never interferes with the central (marketing /
 * superadmin) panel, even when a tenant has a fully verified, SSL-active
 * canonical custom domain that would otherwise trigger a 301.
 */
class CentralPanelUnaffectedTest extends TestCase
{
    use RefreshDatabase;

    protected $connectionsToTransact = ['mysql', 'central'];

    private function centralHost(): string
    {
        $hosts = config('tenancy.central_domains', []);
        if (empty($hosts)) {
            config(['tenancy.central_domains' => ['localhost']]);

            return 'localhost';
        }

        return $hosts[0];
    }

    private function seedTenantWithCanonicalCustomDomain(): void
    {
        $tenant = Tenant::create([
            'id' => 'canon',
            'name' => 'Canon',
            'slug' => 'canon',
            'status' => 'active',
            'admin_email' => 'admin@canon.test',
            'admin_name' => 'Admin Canon',
        ]);

        // A verified + ssl-active custom domain: this is exactly the state that
        // would 301 a tenant subdomain. Central must still be untouched.
        Domain::create([
            'tenant_id' => $tenant->id,
            'domain' => 'club.example.org',
            'is_primary' => true,
            'is_verified' => true,
            'verified_at' => now(),
            'ssl_status' => 'active',
        ]);
    }

    public function test_central_home_is_served_not_redirected(): void
    {
        config(['custom_domain.force_https' => true, 'custom_domain.redirect_to_canonical' => true]);
        $this->seedTenantWithCanonicalCustomDomain();

        $response = $this->get('http://'.$this->centralHost().'/');

        // 200 (served), NOT a 301 to any custom domain.
        $response->assertStatus(200);
        $this->assertNull($response->headers->get('Location'));
    }

    public function test_central_sitemap_is_served_not_redirected(): void
    {
        config(['custom_domain.force_https' => true, 'custom_domain.redirect_to_canonical' => true]);
        $this->seedTenantWithCanonicalCustomDomain();

        $response = $this->get('http://'.$this->centralHost().'/sitemap.xml');

        $response->assertStatus(200);
        $this->assertStringStartsWith('application/xml', (string) $response->headers->get('Content-Type'));
        $this->assertNull($response->headers->get('Location'));
    }
}
