<?php

declare(strict_types=1);

namespace Tests\Feature\CustomDomain;

use App\Http\Controllers\Web\TenantSeoController;
use App\Models\AppSetting;
use App\Support\Settings\Settings;
use Illuminate\Support\Facades\Event;
use Stancl\Tenancy\Events\TenantCreated;
use Stancl\Tenancy\Events\TenantDeleted;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\Feature\Tenancy\CreatesTenant;
use Tests\TestCase;

/**
 * Tenant sitemap.xml / robots.txt are exercised at the controller level inside
 * an initialized tenant context. Tenant HTTP routes 404 in the local test
 * harness (no per-tenant routing), so we invoke the controller directly — the
 * controller is the unit of behaviour we care about.
 */
class TenantSeoSurfaceTest extends TestCase
{
    use CreatesTenant;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Event::fake([TenantCreated::class, TenantDeleted::class]);
    }

    public function test_sitemap_lists_home_and_is_valid_xml(): void
    {
        $tenant = $this->createTestTenant('seoalpha');

        try {
            tenancy()->initialize($tenant);

            $response = (new TenantSeoController)->sitemap();

            $this->assertSame(200, $response->getStatusCode());
            $this->assertStringStartsWith('application/xml', (string) $response->headers->get('Content-Type'));

            $body = $response->getContent();
            $this->assertStringContainsString('<urlset', $body);
            $this->assertStringContainsString(route('public.home'), $body);
        } finally {
            tenancy()->end();
        }
    }

    public function test_sitemap_omits_disabled_module_pages(): void
    {
        $tenant = $this->createTestTenant('seobeta');

        try {
            tenancy()->initialize($tenant);

            // Ensure events module is OFF for this tenant.
            AppSetting::query()->updateOrCreate(['key' => 'modules.events'], ['value_string' => '0']);
            Settings::flushCache();

            $body = (new TenantSeoController)->sitemap()->getContent();

            $this->assertStringNotContainsString('/events', $body);
        } finally {
            tenancy()->end();
        }
    }

    public function test_robots_advertises_tenant_sitemap_and_blocks_admin(): void
    {
        $tenant = $this->createTestTenant('seogamma');

        try {
            tenancy()->initialize($tenant);

            $response = (new TenantSeoController)->robots();
            $body = $response->getContent();

            $this->assertSame(200, $response->getStatusCode());
            $this->assertStringContainsString('Disallow: /admin', $body);
            $this->assertStringContainsString('Sitemap: '.route('public.sitemap'), $body);
        } finally {
            tenancy()->end();
        }
    }
}
