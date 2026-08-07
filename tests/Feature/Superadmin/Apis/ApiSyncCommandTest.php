<?php

namespace Tests\Feature\Superadmin\Apis;

use App\Models\ApiEndpoint;
use Tests\Concerns\RefreshTwoDatabases;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class ApiSyncCommandTest extends TestCase
{
    use RefreshTwoDatabases;

    public function test_syncs_known_tenant_api_route(): void
    {
        Route::middleware('api')->prefix('api/v1')->group(function () {
            Route::get(
                'members/{member}',
                [\Tests\Feature\Superadmin\Apis\Stubs\FakeMembersController::class, 'show']
            )
                ->name('tenant-api.members.show')
                ->middleware('auth:sanctum');
        });

        $this->artisan('apis:sync')->assertExitCode(0);

        $endpoint = ApiEndpoint::where('uri', 'api/v1/members/{member}')->first();
        $this->assertNotNull($endpoint);
        $this->assertSame('Members', $endpoint->tag);
        $this->assertTrue($endpoint->auth_required);
        $this->assertNotNull($endpoint->last_synced_at);
    }

    public function test_idempotent_on_rerun(): void
    {
        Route::middleware('api')->prefix('api/v1')->group(function () {
            Route::get(
                'news',
                [\Tests\Feature\Superadmin\Apis\Stubs\FakeMembersController::class, 'show']
            )->middleware('auth:sanctum');
        });

        $this->artisan('apis:sync');
        $first = ApiEndpoint::count();
        $this->artisan('apis:sync');
        $this->assertSame($first, ApiEndpoint::count());
    }

    public function test_marks_vanished_routes_as_orphaned(): void
    {
        ApiEndpoint::create([
            'method' => 'GET',
            'uri' => 'api/v1/zombies',
            'tag' => 'Zombies',
            'middleware' => [],
            'last_synced_at' => now()->subDay(),
            'auth_required' => false,
        ]);

        $this->artisan('apis:sync');

        $this->assertTrue(ApiEndpoint::where('uri', 'api/v1/zombies')->first()->is_orphaned);
    }
}
