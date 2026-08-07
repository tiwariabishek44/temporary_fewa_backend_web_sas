<?php

namespace Tests\Feature\Api\V1\Central;

use Illuminate\Support\Facades\DB;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class OrgsApiTest extends TestCase
{
    use RefreshDatabase;

    protected $connectionsToTransact = ['mysql', 'central'];

    protected function setUp(): void
    {
        parent::setUp();

        config(['app.domain' => 'fewaoms.test']);
    }

    public function test_list_returns_only_active_tenants_with_primary_domains_and_branding(): void
    {
        $this->seedTenant('acme', 'Acme Cooperative', 'active', branding: [
            'app_name' => 'Acme Members',
            'logo_url' => 'https://cdn.example/acme.png',
            'primary_color' => '#FF0000',
            'secondary_color' => '#00FF00',
            'accent_color' => '#0000FF',
        ]);
        $this->seedTenant('beta', 'Beta Federation', 'active');
        $this->seedTenant('trialco', 'Trial Co', 'trial');
        $this->seedTenant('suspendedco', 'Suspended Co', 'suspended');

        $response = $this->getJson('/api/v1/orgs');

        $response->assertOk();
        $response->assertJsonStructure([
            'data' => [
                '*' => ['id', 'name', 'slug', 'domain', 'status', 'branding' => [
                    'app_name', 'logo_url', 'primary_color', 'secondary_color', 'accent_color',
                ]],
            ],
            'meta' => ['count'],
            'error',
        ]);

        $payload = $response->json();

        $this->assertNull($payload['error']);
        $this->assertSame(2, $payload['meta']['count']);
        $this->assertCount(2, $payload['data']);

        $slugs = array_column($payload['data'], 'slug');
        $this->assertSame(['acme', 'beta'], $slugs, 'Orgs must be ordered by name and exclude non-active statuses');

        $acme = collect($payload['data'])->firstWhere('slug', 'acme');
        $this->assertSame('acme.fewaoms.test', $acme['domain']);
        $this->assertSame('Acme Members', $acme['branding']['app_name']);
        $this->assertSame('#FF0000', $acme['branding']['primary_color']);
        $this->assertSame('https://cdn.example/acme.png', $acme['branding']['logo_url']);

        $beta = collect($payload['data'])->firstWhere('slug', 'beta');
        $this->assertSame('beta.fewaoms.test', $beta['domain']);
        $this->assertSame('Beta Federation', $beta['branding']['app_name']);
    }

    public function test_list_returns_empty_array_when_no_active_tenants(): void
    {
        $this->seedTenant('trialco', 'Trial Co', 'trial');
        $this->seedTenant('suspendedco', 'Suspended Co', 'suspended');

        $response = $this->getJson('/api/v1/orgs');

        $response->assertOk();
        $this->assertSame([], $response->json('data'));
        $this->assertSame(0, $response->json('meta.count'));
    }

    public function test_list_is_public_no_auth_required(): void
    {
        $this->seedTenant('public-org', 'Public Org', 'active');

        $response = $this->getJson('/api/v1/orgs');

        $response->assertOk();
        $response->assertJsonPath('data.0.slug', 'public-org');
    }

    public function test_lookup_returns_active_tenant(): void
    {
        $this->seedTenant('acme', 'Acme Cooperative', 'active', branding: [
            'app_name' => 'Acme Members',
            'primary_color' => '#FF0000',
        ]);

        $response = $this->getJson('/api/v1/orgs/acme');

        $response->assertOk();
        $response->assertJsonPath('data.slug', 'acme');
        $response->assertJsonPath('data.domain', 'acme.fewaoms.test');
        $response->assertJsonPath('data.branding.app_name', 'Acme Members');
        $response->assertJsonPath('data.branding.primary_color', '#FF0000');
        $response->assertJsonPath('error', null);
    }

    public function test_lookup_returns_404_for_unknown_slug(): void
    {
        $response = $this->getJson('/api/v1/orgs/nonexistent');

        $response->assertStatus(404);
        $response->assertJsonPath('error.code', 'ORG_NOT_FOUND');
        $response->assertJsonPath('data', null);
    }

    public function test_lookup_returns_404_for_inactive_tenant(): void
    {
        $this->seedTenant('suspendedco', 'Suspended Co', 'suspended');

        $response = $this->getJson('/api/v1/orgs/suspendedco');

        $response->assertStatus(404);
        $response->assertJsonPath('error.code', 'ORG_NOT_FOUND');
    }

    private function seedTenant(string $slug, string $name, string $status, array $branding = []): void
    {
        DB::connection('central')->table('tenants')->insert([
            'id' => $slug,
            'name' => $name,
            'slug' => $slug,
            'status' => $status,
            'admin_email' => $slug.'@example.com',
            'admin_name' => 'Admin',
            'data' => json_encode($branding === [] ? [] : ['branding' => $branding]),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::connection('central')->table('domains')->insert([
            'tenant_id' => $slug,
            'domain' => $slug,
            'is_primary' => true,
            'is_verified' => true,
            'ssl_status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
