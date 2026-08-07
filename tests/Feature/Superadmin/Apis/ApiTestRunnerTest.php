<?php

namespace Tests\Feature\Superadmin\Apis;

use App\Models\SuperadminUser;
use App\Models\ApiEndpoint;
use App\Models\ApiEndpointRun;
use App\Services\Superadmin\ApiTester\ApiTestRunner;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ApiTestRunnerTest extends TestCase
{
    use RefreshDatabase;

    public function test_injects_auth_headers_and_persists_run(): void
    {
        $this->seedTestTenantCentralRowsOnly();
        $admin = SuperadminUser::create(['name' => 'Tester', 'email' => 'tester+'.uniqid().'@fewaoms.test', 'password' => bcrypt('x'), 'is_active' => true]);
        $endpoint = ApiEndpoint::create([
            'method' => 'GET',
            'uri' => 'api/v1/members/{member}',
            'tag' => 'Members',
            'middleware' => ['auth:sanctum'],
            'auth_required' => true,
            'path_params' => [['name' => 'member', 'type' => 'int']],
            'last_synced_at' => now(),
        ]);

        Http::fake([
            'test.fewaoms.com/*' => Http::response(
                ['data' => ['id' => 1]],
                200,
                ['content-type' => 'application/json']
            ),
        ]);

        $result = app(ApiTestRunner::class)->run(
            endpoint: $endpoint,
            pathParams: ['member' => 1],
            queryParams: [],
            headers: [],
            body: null,
            runAs: 'staff',
            customToken: null,
            dryRun: false,
            actor: $admin,
        );

        $this->assertSame(200, $result->status);
        Http::assertSent(function (HttpRequest $req) {
            $auth = $req->header('Authorization')[0] ?? '';
            $sig = $req->header('X-Tester-Signature')[0] ?? '';
            $runId = $req->header('X-Tester-Run-Id')[0] ?? '';
            return str_starts_with($auth, 'Bearer ')
                && $sig === hash_hmac('sha256', $runId, (string) config('app.key'))
                && $req->url() === 'https://test.fewaoms.com/api/v1/members/1';
        });

        $run = ApiEndpointRun::first();
        $this->assertSame(200, $run->response_status);
        $authStored = $run->request_headers['Authorization'] ?? null;
        $this->assertNotNull($authStored);
        $this->assertStringContainsString(
            '****',
            $authStored,
            'Stored Authorization header must be redacted'
        );
    }

    public function test_dry_run_attaches_header(): void
    {
        $this->seedTestTenantCentralRowsOnly();
        $admin = SuperadminUser::create(['name' => 'Tester', 'email' => 'tester+'.uniqid().'@fewaoms.test', 'password' => bcrypt('x'), 'is_active' => true]);
        $endpoint = ApiEndpoint::create([
            'method' => 'POST',
            'uri' => 'api/v1/members',
            'tag' => 'Members',
            'middleware' => ['auth:sanctum'],
            'auth_required' => true,
            'path_params' => [],
            'last_synced_at' => now(),
        ]);

        Http::fake(['test.fewaoms.com/*' => Http::response(['ok' => true], 201)]);

        app(ApiTestRunner::class)->run(
            endpoint: $endpoint,
            pathParams: [],
            queryParams: [],
            headers: [],
            body: ['name' => 'X'],
            runAs: 'staff',
            customToken: null,
            dryRun: true,
            actor: $admin,
        );

        Http::assertSent(fn (HttpRequest $req) => ($req->header('X-Tester-Dry-Run')[0] ?? null) === '1');
    }

    public function test_fifo_prune_keeps_pinned(): void
    {
        $this->seedTestTenantCentralRowsOnly();
        $admin = SuperadminUser::create(['name' => 'Tester', 'email' => 'tester+'.uniqid().'@fewaoms.test', 'password' => bcrypt('x'), 'is_active' => true]);
        $endpoint = ApiEndpoint::create([
            'method' => 'GET',
            'uri' => 'api/v1/ping',
            'tag' => 'Health',
            'middleware' => [],
            'auth_required' => false,
            'path_params' => [],
            'last_synced_at' => now(),
        ]);

        ApiEndpointRun::create([
            'api_endpoint_id' => $endpoint->id,
            'run_as' => 'anonymous',
            'request_method' => 'GET',
            'request_uri' => 'api/v1/ping',
            'request_headers' => [],
            'response_status' => 200,
            'response_headers' => [],
            'response_body' => '{}',
            'response_size_bytes' => 2,
            'duration_ms' => 1,
            'pinned' => true,
            'created_at' => now()->subDays(30),
        ]);

        Http::fake(['test.fewaoms.com/*' => Http::response('{}', 200)]);

        for ($i = 0; $i < 55; $i++) {
            app(ApiTestRunner::class)->run(
                endpoint: $endpoint,
                pathParams: [],
                queryParams: [],
                headers: [],
                body: null,
                runAs: 'anonymous',
                customToken: null,
                dryRun: false,
                actor: $admin,
            );
        }

        $this->assertSame(
            51,
            ApiEndpointRun::where('api_endpoint_id', $endpoint->id)->count(),
            'Pinned row should survive FIFO prune of 50'
        );
    }

    public function test_run_targets_provided_domain_not_config_default(): void
    {
        $this->seedTestTenantCentralRowsOnly();

        \Illuminate\Support\Facades\Http::fake([
            'other-tenant.test/*' => \Illuminate\Support\Facades\Http::response(['ok' => true], 200),
            'test.fewaoms.com/*' => \Illuminate\Support\Facades\Http::response(['wrong' => true], 500),
        ]);

        $endpoint = \App\Models\ApiEndpoint::create([
            'method' => 'GET',
            'uri' => 'api/v1/ping',
            'tag' => 'Health',
            'middleware' => [],
            'auth_required' => false,
            'path_params' => [],
            'last_synced_at' => now(),
        ]);

        $admin = \App\Models\SuperadminUser::create([
            'name' => 'X',
            'email' => 'x+'.uniqid().'@fewaoms.test',
            'password' => bcrypt('x'),
            'is_active' => true,
        ]);

        $result = app(\App\Services\Superadmin\ApiTester\ApiTestRunner::class)->run(
            endpoint: $endpoint,
            pathParams: [],
            queryParams: [],
            headers: [],
            body: null,
            runAs: 'anonymous',
            customToken: null,
            dryRun: false,
            actor: $admin,
            targetDomain: 'other-tenant.test',
        );

        $this->assertSame(200, $result->status);
    }

    private function seedTestTenantCentralRowsOnly(string $label = 'Staff'): \App\Models\Tenant
    {
        $tenant = \App\Models\Tenant::firstOrCreate(
            ['id' => 'api-test-tenant'],
            [
                'name' => 'API Test Tenant',
                'slug' => 'api-test',
                'status' => 'active',
                'is_system' => true,
                'admin_email' => 'admin@api-test.test',
                'admin_name' => 'Admin api-test',
            ]
        );

        if (! $tenant->domains()->where('domain', 'test.fewaoms.com')->exists()) {
            $tenant->domains()->create(['domain' => 'test.fewaoms.com']);
        }

        \App\Models\TenantTestCredential::updateOrCreate(
            ['tenant_id' => $tenant->id, 'label' => $label],
            [
                'username' => 'tester-'.strtolower($label).'@api-test.test',
                'token_encrypted' => 'fake-token-for-test',
                'last_rotated_at' => now(),
                'is_default' => $label === 'Staff',
            ]
        );

        return $tenant;
    }
}
