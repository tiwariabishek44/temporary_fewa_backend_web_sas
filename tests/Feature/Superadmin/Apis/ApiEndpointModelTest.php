<?php

namespace Tests\Feature\Superadmin\Apis;

use App\Models\ApiEndpoint;
use App\Models\ApiEndpointFixture;
use App\Models\ApiEndpointRun;
use App\Models\Tenant;
use App\Models\TenantTestCredential;
use Tests\Concerns\RefreshTwoDatabases;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ApiEndpointModelTest extends TestCase
{
    use RefreshTwoDatabases;

    public function test_endpoint_runs_and_fixtures_relationships(): void
    {
        $endpoint = ApiEndpoint::create([
            'method' => 'GET',
            'uri' => 'api/v1/members/{member}',
            'tag' => 'Members',
            'auth_required' => true,
            'middleware' => ['auth:sanctum'],
            'path_params' => [['name' => 'member', 'type' => 'int']],
            'last_synced_at' => now(),
        ]);

        $run = ApiEndpointRun::create([
            'api_endpoint_id' => $endpoint->id,
            'run_as' => 'staff',
            'request_method' => 'GET',
            'request_uri' => 'api/v1/members/1',
            'request_headers' => ['Accept' => 'application/json'],
            'response_status' => 200,
            'response_headers' => [],
            'response_body' => '{}',
            'response_size_bytes' => 2,
            'duration_ms' => 50,
        ]);

        $fixture = ApiEndpointFixture::create([
            'api_endpoint_id' => $endpoint->id,
            'name' => 'successful_show',
            'response_status' => 200,
            'response_headers' => [],
            'response_body' => '{"ok":true}',
        ]);

        $this->assertTrue($endpoint->runs->contains($run));
        $this->assertTrue($endpoint->fixtures->contains($fixture));
        $this->assertSame($endpoint->id, $run->endpoint->id);
        $this->assertSame(['Accept' => 'application/json'], $run->request_headers);
    }

    public function test_pinned_fixture_for_status_returns_match(): void
    {
        $endpoint = ApiEndpoint::create([
            'method' => 'POST',
            'uri' => 'api/v1/x',
            'tag' => 'X',
            'middleware' => [],
            'path_params' => [],
            'last_synced_at' => now(),
        ]);

        ApiEndpointFixture::create([
            'api_endpoint_id' => $endpoint->id,
            'name' => 'success',
            'response_status' => 200,
            'response_headers' => [],
            'response_body' => '{}',
        ]);
        ApiEndpointFixture::create([
            'api_endpoint_id' => $endpoint->id,
            'name' => 'invalid',
            'response_status' => 422,
            'response_headers' => [],
            'response_body' => '{}',
        ]);

        $this->assertSame('success', $endpoint->pinnedFixtureForStatus(200)->name);
        $this->assertSame('invalid', $endpoint->pinnedFixtureForStatus(422)->name);
        $this->assertNull($endpoint->pinnedFixtureForStatus(500));
    }

    public function test_tenant_test_credential_token_is_encrypted_at_rest(): void
    {
        $tenant = Tenant::create([
            'id' => 'cred-tenant',
            'name' => 'Cred Tenant',
            'slug' => 'cred',
            'status' => 'active',
            'admin_email' => 'admin@cred.test',
            'admin_name' => 'Admin',
        ]);

        $cred = TenantTestCredential::create([
            'tenant_id' => $tenant->id,
            'label' => 'Superadmin',
            'username' => 'tester-superadmin@fewaoms.com',
            'token_encrypted' => 'plain-token-abc',
            'last_rotated_at' => now(),
            'is_default' => true,
        ]);

        $raw = DB::connection('central')
            ->table('tenant_test_credentials')
            ->where('id', $cred->id)
            ->value('token_encrypted');

        $this->assertNotSame('plain-token-abc', $raw, 'Token must not persist in plaintext');
        $this->assertSame('plain-token-abc', $cred->fresh()->token_encrypted);
    }
}
