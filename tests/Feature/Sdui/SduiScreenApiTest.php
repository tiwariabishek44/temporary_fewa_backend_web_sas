<?php

namespace Tests\Feature\Sdui;

use App\Models\Tenant;
use App\Models\User;
use App\Services\Sdui\SduiLayoutResolver;
use Database\Seeders\AppSettingsSeeder;
use Database\Seeders\SduiFederationLayoutSeeder;
use Laravel\Sanctum\Sanctum;
use Stancl\Tenancy\Middleware\InitializeTenancyByDomainOrSubdomain;
use Stancl\Tenancy\Middleware\PreventAccessFromCentralDomains;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class SduiScreenApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware([PreventAccessFromCentralDomains::class, InitializeTenancyByDomainOrSubdomain::class]);
    }

    /** @see SduiNavApiTest::resolvesTo() — also signs in, since SDUI is auth-only. */
    private function resolvesTo(?string $key): void
    {
        Sanctum::actingAs(User::factory()->create());

        $this->app->instance(SduiLayoutResolver::class, new class($key) extends SduiLayoutResolver
        {
            public function __construct(private readonly ?string $key) {}

            public function resolveKey(?Tenant $tenant): ?string
            {
                return $this->key;
            }
        });
    }

    public function test_screen_home_returns_sdui_sections_envelope(): void
    {
        $this->seed(AppSettingsSeeder::class);
        $this->seed(SduiFederationLayoutSeeder::class);
        $this->resolvesTo('federation');

        $response = $this->getJson('/api/v1/app/screen/home', ['X-App-Version' => '1.4.0']);

        $response->assertOk()
            ->assertJsonPath('data.screen', 'home')
            ->assertJsonPath('data.sections.0.widget', 'hero_banner')
            ->assertJsonPath('error', null);
        $this->assertIsArray($response->json('data.sections'));
    }

    public function test_legacy_app_home_endpoint_is_unchanged(): void
    {
        $this->seed(AppSettingsSeeder::class);

        // Legacy endpoint still returns its keyed shape, NOT the SDUI sections[].
        // It is not behind `app.version`, so it needs no header.
        $response = $this->getJson('/api/v1/app/home');

        $response->assertOk();
        $this->assertArrayHasKey('hero', $response->json('data'));
        $this->assertArrayNotHasKey('sections', $response->json('data'));
    }

    public function test_unsupported_screen_returns_404(): void
    {
        $this->seed(AppSettingsSeeder::class);
        $this->seed(SduiFederationLayoutSeeder::class);
        $this->resolvesTo('federation');

        $this->getJson('/api/v1/app/screen/profile', ['X-App-Version' => '1.4.0'])
            ->assertStatus(404);
    }

    public function test_a_client_cannot_choose_the_layout(): void
    {
        $this->seed(AppSettingsSeeder::class);
        $this->seed(SduiFederationLayoutSeeder::class);
        $this->resolvesTo('federation');

        $this->getJson('/api/v1/app/screen/home?layout=someone_elses', ['X-App-Version' => '1.4.0'])
            ->assertOk()
            ->assertJsonPath('data.sections.0.widget', 'hero_banner');
    }

    public function test_a_tenant_with_no_layout_gets_409_not_a_confusing_404(): void
    {
        $this->seed(AppSettingsSeeder::class);
        $this->resolvesTo(null);

        $this->getJson('/api/v1/app/screen/home', ['X-App-Version' => '1.4.0'])
            ->assertStatus(409)
            ->assertJsonPath('error.code', 'sdui_layout_unassigned');
    }

    public function test_a_layout_key_that_does_not_exist_returns_404(): void
    {
        $this->seed(AppSettingsSeeder::class);
        $this->seed(SduiFederationLayoutSeeder::class);
        $this->resolvesTo('nope');

        $this->getJson('/api/v1/app/screen/home', ['X-App-Version' => '1.4.0'])->assertStatus(404);
    }

    public function test_the_version_gate_fails_closed_without_the_header(): void
    {
        $this->seed(AppSettingsSeeder::class);
        $this->seed(SduiFederationLayoutSeeder::class);
        $this->resolvesTo('federation');

        $this->getJson('/api/v1/app/screen/home')
            ->assertStatus(400)
            ->assertJsonPath('error.code', 'app_version_required');
    }

    public function test_an_unauthenticated_request_is_rejected(): void
    {
        // Home is auth-only: membership_card cannot be composed for an anonymous
        // viewer, and the app boots straight to login.
        $this->seed(AppSettingsSeeder::class);
        $this->seed(SduiFederationLayoutSeeder::class);

        $this->getJson('/api/v1/app/screen/home', ['X-App-Version' => '1.4.0'])->assertStatus(401);
    }
}
