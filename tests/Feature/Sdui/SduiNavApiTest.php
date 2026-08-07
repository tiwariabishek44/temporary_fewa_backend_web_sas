<?php

namespace Tests\Feature\Sdui;

use App\Models\Tenant;
use App\Models\User;
use App\Services\Sdui\SduiLayoutResolver;
use Database\Seeders\SduiFederationLayoutSeeder;
use Laravel\Sanctum\Sanctum;
use Stancl\Tenancy\Middleware\InitializeTenancyByDomainOrSubdomain;
use Stancl\Tenancy\Middleware\PreventAccessFromCentralDomains;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class SduiNavApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware([PreventAccessFromCentralDomains::class, InitializeTenancyByDomainOrSubdomain::class]);
    }

    /**
     * The layout is a property of the tenant, and these tests run without tenancy
     * middleware, so `tenant()` is null. Stub the resolver rather than reach for
     * `?layout=` — that parameter is gone, because it let any caller read any
     * tenant's layout.
     */
    private function resolvesTo(?string $key): void
    {
        // SDUI is authenticated-only — there is no guest home. Every test that
        // resolves a layout is, by definition, a signed-in one.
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

    public function test_nav_endpoint_returns_tabs_for_the_tenants_layout(): void
    {
        $this->seed(SduiFederationLayoutSeeder::class);
        $this->resolvesTo('federation');

        $response = $this->getJson('/api/v1/app/nav', ['X-App-Version' => '1.4.0']);

        $response->assertOk()
            ->assertJsonPath('data.tabs.0.id', 'home')
            ->assertJsonPath('data.tabs.4.id', 'you');
    }

    public function test_a_client_cannot_choose_the_layout(): void
    {
        // `?layout=` was an authorization hole: no ownership check anywhere. It is
        // now ignored entirely — the tenant decides.
        $this->seed(SduiFederationLayoutSeeder::class);
        $this->resolvesTo('federation');

        $response = $this->getJson('/api/v1/app/nav?layout=someone_elses', ['X-App-Version' => '1.4.0']);

        $response->assertOk()->assertJsonPath('data.tabs.0.id', 'home');
    }

    public function test_a_tenant_with_no_layout_gets_409_not_a_confusing_404(): void
    {
        $this->resolvesTo(null);

        $this->getJson('/api/v1/app/nav', ['X-App-Version' => '1.4.0'])
            ->assertStatus(409)
            ->assertJsonPath('error.code', 'sdui_layout_unassigned');
    }

    public function test_a_layout_key_that_does_not_exist_returns_404(): void
    {
        $this->seed(SduiFederationLayoutSeeder::class);
        $this->resolvesTo('nope');

        $this->getJson('/api/v1/app/nav', ['X-App-Version' => '1.4.0'])->assertStatus(404);
    }

    public function test_an_unauthenticated_request_is_rejected(): void
    {
        // Home is auth-only. These routes used to sit in the public throttle group
        // with no `auth:sanctum` at all.
        $this->seed(SduiFederationLayoutSeeder::class);

        $this->getJson('/api/v1/app/nav', ['X-App-Version' => '1.4.0'])->assertStatus(401);
    }

    public function test_the_version_gate_fails_closed_without_the_header(): void
    {
        // It used to default to '999.0.0', so every floor passed and an old app
        // received widgets it could not draw — which then vanished silently.
        $this->seed(SduiFederationLayoutSeeder::class);
        $this->resolvesTo('federation');

        $this->getJson('/api/v1/app/nav')
            ->assertStatus(400)
            ->assertJsonPath('error.code', 'app_version_required');

        $this->getJson('/api/v1/app/nav', ['X-App-Version' => 'not-a-version'])
            ->assertStatus(400);
    }
}
