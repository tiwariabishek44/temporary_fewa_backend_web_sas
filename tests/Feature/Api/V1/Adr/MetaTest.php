<?php

namespace Tests\Feature\Api\V1\Adr;

use App\Models\AppSetting;
use Stancl\Tenancy\Middleware\InitializeTenancyByDomainOrSubdomain;
use Stancl\Tenancy\Middleware\PreventAccessFromCentralDomains;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class MetaTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // Tenant API routes are domain-restricted; bypass tenancy guards so
        // route + controller logic can be tested in isolation.
        $this->withoutMiddleware([
            PreventAccessFromCentralDomains::class,
            InitializeTenancyByDomainOrSubdomain::class,
        ]);

        AppSetting::query()->updateOrCreate(
            ['key' => 'modules.adr_reporting'],
            ['value_bool' => true]
        );
    }

    public function test_meta_endpoint_is_public_and_returns_enums(): void
    {
        $response = $this->getJson('/api/v1/adr/meta');

        $response->assertOk()
            ->assertJsonPath('error', null)
            ->assertJsonPath('data.enums.gender.0.value', 'male')
            ->assertJsonPath('data.enums.seriousness.1.value', 'non_serious')
            ->assertJsonPath('data.attachments.max_count', 3)
            ->assertJsonPath('data.attachments.max_size_kb', 5120)
            ->assertJsonPath('data.field_limits.reaction_description_max', 5000);
    }
}
