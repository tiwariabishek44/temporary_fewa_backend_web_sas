<?php

namespace Tests\Feature\Marketing;

use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class SeoSurfaceTest extends TestCase
{
    use RefreshDatabase;

    protected $connectionsToTransact = ['mysql', 'central'];

    private function host(): string
    {
        $hosts = config('tenancy.central_domains', []);
        if (empty($hosts)) {
            config(['tenancy.central_domains' => ['localhost']]);
            return 'localhost';
        }
        return $hosts[0];
    }

    public function test_sitemap_serves_xml_with_marketing_routes(): void
    {
        $response = $this->get('http://' . $this->host() . '/sitemap.xml');

        $response->assertStatus(200);
        $this->assertStringStartsWith('application/xml', $response->headers->get('Content-Type'));

        $body = $response->getContent();
        $this->assertStringContainsString('<urlset', $body);
        $this->assertStringContainsString(route('marketing.home'), $body);
        $this->assertStringContainsString(route('marketing.pricing'), $body);
        $this->assertStringContainsString(route('marketing.signup.show'), $body);
    }

    public function test_robots_blocks_superadmin_and_advertises_sitemap(): void
    {
        $response = $this->get('http://' . $this->host() . '/robots.txt');

        $response->assertStatus(200);
        $body = $response->getContent();

        $this->assertStringContainsString('Disallow: /superadmin', $body);
        $this->assertStringContainsString('Sitemap: ', $body);
        $this->assertStringContainsString(route('marketing.sitemap'), $body);
    }
}
