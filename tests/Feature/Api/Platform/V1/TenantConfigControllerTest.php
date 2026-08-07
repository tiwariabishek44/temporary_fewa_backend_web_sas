<?php

namespace Tests\Feature\Api\Platform\V1;

use App\Http\Controllers\Api\Platform\V1\TenantConfigController;
use App\Models\Tenant;
use Illuminate\Support\Facades\Event;
use Stancl\Tenancy\Events\TenantCreated;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class TenantConfigControllerTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        // Suppress stancl's TenantCreated pipeline (CreateDatabase job) so
        // tests don't need a real MySQL database per tenant.
        Event::fake([TenantCreated::class]);
    }

    private function makeTenant(array $overrides = []): Tenant
    {
        return Tenant::create(array_merge([
            'id' => 'tenant-config-'.uniqid(),
            'name' => 'Tenant Config Tenant',
            'slug' => 'tenant-config-'.uniqid(),
            'admin_email' => 'admin@tenant-config.test',
            'admin_name' => 'TC Admin',
            'status' => 'active',
        ], $overrides));
    }

    /** @test */
    public function it_returns_success_envelope_with_variant(): void
    {
        $this->makeTenant([
            'slug' => 'ncda',
            'platform_settings' => ['ui' => ['renewal_card_variant' => 'progress_bar']],
        ]);

        $response = $this->getJson('/api/platform/v1/tenant-config/ncda');

        $response->assertOk()
            ->assertJson([
                'data' => [
                    'tenant_slug' => 'ncda',
                    'schema_version' => 1,
                    'ui' => ['renewal_card_variant' => 'progress_bar'],
                ],
                'error' => null,
            ]);
    }

    /** @test */
    public function it_returns_default_variant_when_unset(): void
    {
        $this->makeTenant(['slug' => 'fresh', 'platform_settings' => null]);

        $response = $this->getJson('/api/platform/v1/tenant-config/fresh');

        $response->assertOk()
            ->assertJsonPath('data.ui.renewal_card_variant', 'progress_bar');
    }

    /** @test */
    public function it_returns_404_envelope_for_unknown_slug(): void
    {
        $response = $this->getJson('/api/platform/v1/tenant-config/does-not-exist');

        $response->assertNotFound()
            ->assertJson([
                'data' => null,
                'error' => [
                    'code' => 'TENANT_NOT_FOUND',
                    'message' => 'Unknown tenant slug.',
                ],
            ]);
    }

    /** @test */
    public function it_sets_public_cache_headers(): void
    {
        $this->makeTenant(['slug' => 'cached']);

        $response = $this->getJson('/api/platform/v1/tenant-config/cached');

        // Symfony's HeaderBag normalises Cache-Control directives into
        // alphabetical order, so compare the directive sets rather than
        // the literal string ordering.
        $normalise = static function (string $value): array {
            $parts = array_map('trim', explode(',', $value));
            sort($parts);
            return $parts;
        };

        $this->assertSame(
            $normalise(TenantConfigController::CACHE_CONTROL),
            $normalise((string) $response->headers->get('Cache-Control')),
        );
    }

    /** @test */
    public function it_returns_404_for_non_active_tenant(): void
    {
        $this->makeTenant(['slug' => 'paused', 'status' => 'suspended']);

        $response = $this->getJson('/api/platform/v1/tenant-config/paused');

        $response->assertNotFound()
            ->assertJsonPath('error.code', 'TENANT_NOT_FOUND');
    }
}
