<?php

namespace Tests\Feature\Superadmin\Apis;

use App\Livewire\Superadmin\System\Apis\Tabs\TryItTab;
use App\Models\SuperadminUser;
use App\Models\ApiEndpoint;
use App\Models\ApiEndpointFixture;
use App\Models\ApiEndpointRun;
use App\Support\ApiTester\CurlExporter;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\TestCase;

class TryItTabTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // Provide a default tenant matching the config domain so
        // TargetTenantResolver's fallback can find something for tests
        // that don't explicitly create one.
        if (! \App\Models\Tenant::where('id', 'default-test')->exists()) {
            $tenant = \App\Models\Tenant::create([
                'id' => 'default-test',
                'name' => 'Default Test',
                'slug' => 'default-test',
                'status' => 'active',
                'is_system' => true,
                'admin_email' => 'admin@test.fewaoms.com',
                'admin_name' => 'Admin Default Test',
            ]);
            $tenant->domains()->create(['domain' => 'test.fewaoms.com']);
        }
    }

    public function test_send_invokes_runner_and_renders_response(): void
    {
        $admin = SuperadminUser::create(['name' => 'Tester', 'email' => 'tester+'.uniqid().'@fewaoms.test', 'password' => bcrypt('x'), 'is_active' => true]);
        $this->actingAs($admin, 'superadmin');

        $endpoint = ApiEndpoint::create([
            'method' => 'GET',
            'uri' => 'api/v1/ping',
            'tag' => 'Health',
            'middleware' => [],
            'auth_required' => false,
            'path_params' => [],
            'last_synced_at' => now(),
        ]);

        Http::fake([
            'test.fewaoms.com/*' => Http::response(['ok' => true], 200),
        ]);

        Livewire::test(TryItTab::class, ['endpointId' => $endpoint->id])
            ->set('runAs', 'anonymous')
            ->call('send')
            ->assertSet('responseStatus', 200);

        $this->assertSame(1, ApiEndpointRun::count());
    }

    public function test_invalid_json_body_dispatches_toast_and_does_not_send(): void
    {
        $admin = SuperadminUser::create(['name' => 'Tester', 'email' => 'tester+'.uniqid().'@fewaoms.test', 'password' => bcrypt('x'), 'is_active' => true]);
        $this->actingAs($admin, 'superadmin');

        $endpoint = ApiEndpoint::create([
            'method' => 'POST',
            'uri' => 'api/v1/things',
            'tag' => 'Things',
            'middleware' => [],
            'auth_required' => false,
            'path_params' => [],
            'last_synced_at' => now(),
        ]);

        Http::fake();

        Livewire::test(TryItTab::class, ['endpointId' => $endpoint->id])
            ->set('runAs', 'anonymous')
            ->set('body', '{not valid json')
            ->call('send')
            ->assertDispatched('toast');

        $this->assertSame(0, ApiEndpointRun::count());
    }

    public function test_save_as_fixture_persists_response(): void
    {
        $admin = SuperadminUser::create(['name' => 'Tester', 'email' => 'tester+'.uniqid().'@fewaoms.test', 'password' => bcrypt('x'), 'is_active' => true]);
        $this->actingAs($admin, 'superadmin');

        $endpoint = ApiEndpoint::create([
            'method' => 'GET',
            'uri' => 'api/v1/x',
            'tag' => 'X',
            'middleware' => [],
            'auth_required' => false,
            'path_params' => [],
            'last_synced_at' => now(),
        ]);

        Livewire::test(TryItTab::class, ['endpointId' => $endpoint->id])
            ->set('responseStatus', 200)
            ->set('responseBody', '{"ok":true}')
            ->set('responseHeaders', ['content-type' => 'application/json'])
            ->call('saveAsFixture', 'success_basic');

        $this->assertSame(1, ApiEndpointFixture::count());
        $this->assertSame('success_basic', ApiEndpointFixture::first()->name);
    }

    public function test_pin_last_run_marks_latest_run_pinned(): void
    {
        $admin = SuperadminUser::create(['name' => 'Tester', 'email' => 'tester+'.uniqid().'@fewaoms.test', 'password' => bcrypt('x'), 'is_active' => true]);
        $this->actingAs($admin, 'superadmin');

        $endpoint = ApiEndpoint::create([
            'method' => 'GET',
            'uri' => 'api/v1/x',
            'tag' => 'X',
            'middleware' => [],
            'auth_required' => false,
            'path_params' => [],
            'last_synced_at' => now(),
        ]);

        $run = ApiEndpointRun::create([
            'api_endpoint_id' => $endpoint->id,
            'run_as' => 'anonymous',
            'request_method' => 'GET',
            'request_uri' => 'https://test.fewaoms.com/api/v1/x',
            'request_headers' => [],
            'response_status' => 200,
            'response_headers' => [],
            'response_body' => '{}',
            'response_size_bytes' => 2,
            'duration_ms' => 5,
        ]);

        Livewire::test(TryItTab::class, ['endpointId' => $endpoint->id])
            ->call('pinLastRunToHistory');

        $this->assertTrue($run->fresh()->pinned);
    }

    public function test_body_is_scaffolded_with_typed_placeholders_from_request_rules(): void
    {
        $admin = SuperadminUser::create(['name' => 'Tester', 'email' => 'tester+'.uniqid().'@fewaoms.test', 'password' => bcrypt('x'), 'is_active' => true]);
        $this->actingAs($admin, 'superadmin');

        $endpoint = ApiEndpoint::create([
            'method' => 'POST',
            'uri' => 'api/v1/things',
            'tag' => 'Things',
            'middleware' => [],
            'auth_required' => false,
            'path_params' => [],
            'request_rules' => [
                'name' => ['required', 'string', 'max:120'],
                'email' => ['required', 'email'],
                'membership_type_id' => ['required', 'integer', 'min:1'],
                'user_lat' => ['nullable', 'numeric', 'between:-90,90'],
                'accept_terms' => ['accepted'],
                'is_active' => ['boolean'],
                'documents' => ['required', 'array'],
                'documents.*.code' => ['required', 'string'],
                'documents.*.filename' => ['required', 'string'],
            ],
            'last_synced_at' => now(),
        ]);

        $component = Livewire::test(TryItTab::class, ['endpointId' => $endpoint->id]);
        $body = json_decode($component->get('body'), true);

        $this->assertSame('', $body['name']);
        $this->assertSame('user@example.com', $body['email']);
        $this->assertSame(1, $body['membership_type_id'], '_id suffix should beat the integer rule');
        $this->assertSame(27.7172, $body['user_lat'], '_lat suffix should beat the numeric rule');
        $this->assertTrue($body['accept_terms']);
        $this->assertFalse($body['is_active']);
        $this->assertSame([['code' => '', 'filename' => '']], $body['documents']);
    }

    public function test_body_is_empty_when_endpoint_has_no_request_rules(): void
    {
        $admin = SuperadminUser::create(['name' => 'Tester', 'email' => 'tester+'.uniqid().'@fewaoms.test', 'password' => bcrypt('x'), 'is_active' => true]);
        $this->actingAs($admin, 'superadmin');

        $endpoint = ApiEndpoint::create([
            'method' => 'POST',
            'uri' => 'api/v1/things',
            'tag' => 'Things',
            'middleware' => [],
            'auth_required' => false,
            'path_params' => [],
            'last_synced_at' => now(),
        ]);

        Livewire::test(TryItTab::class, ['endpointId' => $endpoint->id])
            ->assertSet('body', '');
    }

    public function test_curl_exporter_produces_shell_safe_command(): void
    {
        $endpoint = ApiEndpoint::create([
            'method' => 'POST',
            'uri' => 'api/v1/things',
            'tag' => 'Things',
            'middleware' => [],
            'auth_required' => true,
            'path_params' => [],
            'last_synced_at' => now(),
        ]);

        $cmd = CurlExporter::build(
            $endpoint,
            'https://test.fewaoms.com/api/v1/things',
            ['Accept' => 'application/json', 'Authorization' => 'Bearer abc'],
            '{"name":"x"}',
        );

        $this->assertStringContainsString('curl -X', $cmd);
        $this->assertStringContainsString('Authorization: Bearer abc', $cmd);
        $this->assertStringContainsString('--data', $cmd);
        $this->assertStringContainsString('test.fewaoms.com/api/v1/things', $cmd);
    }

    public function test_send_uses_resolver_target_domain(): void
    {
        $tenant = \App\Models\Tenant::create([
            'id' => 'tryit-target',
            'name' => 'TryIt Target',
            'slug' => 'tryit-target',
            'status' => 'active',
            'is_system' => true,
            'admin_email' => 'admin@tryit-target.test',
            'admin_name' => 'Admin tryit-target',
        ]);
        $tenant->domains()->create(['domain' => 'tryit-target.test']);

        $admin = \App\Models\SuperadminUser::create([
            'name' => 'A',
            'email' => 'a+'.uniqid().'@fewaoms.test',
            'password' => bcrypt('x'),
            'is_active' => true,
            'preferred_api_tester_tenant_id' => $tenant->id,
        ]);
        $this->actingAs($admin, 'superadmin');

        $endpoint = \App\Models\ApiEndpoint::create([
            'method' => 'GET',
            'uri' => 'api/v1/ping',
            'tag' => 'Health',
            'middleware' => [],
            'auth_required' => false,
            'path_params' => [],
            'last_synced_at' => now(),
        ]);

        \Illuminate\Support\Facades\Http::fake([
            'tryit-target.test/*' => \Illuminate\Support\Facades\Http::response(['ok' => true], 200),
        ]);

        \Livewire\Livewire::test(\App\Livewire\Superadmin\System\Apis\Tabs\TryItTab::class, ['endpointId' => $endpoint->id])
            ->set('runAs', 'anonymous')
            ->call('send')
            ->assertSet('responseStatus', 200);

        \Illuminate\Support\Facades\Http::assertSent(fn ($req) =>
            str_starts_with($req->url(), 'https://tryit-target.test/'));
    }

    public function test_curl_uses_resolver_target_domain(): void
    {
        $tenant = \App\Models\Tenant::create([
            'id' => 'curl-target',
            'name' => 'Curl Target',
            'slug' => 'curl-target',
            'status' => 'active',
            'is_system' => true,
            'admin_email' => 'admin@curl-target.test',
            'admin_name' => 'Admin curl-target',
        ]);
        $tenant->domains()->create(['domain' => 'curl-target.test']);

        $admin = \App\Models\SuperadminUser::create([
            'name' => 'A',
            'email' => 'a+'.uniqid().'@fewaoms.test',
            'password' => bcrypt('x'),
            'is_active' => true,
            'preferred_api_tester_tenant_id' => $tenant->id,
        ]);
        $this->actingAs($admin, 'superadmin');

        $endpoint = \App\Models\ApiEndpoint::create([
            'method' => 'GET',
            'uri' => 'api/v1/ping',
            'tag' => 'Health',
            'middleware' => [],
            'auth_required' => false,
            'path_params' => [],
            'last_synced_at' => now(),
        ]);

        $component = \Livewire\Livewire::test(\App\Livewire\Superadmin\System\Apis\Tabs\TryItTab::class, ['endpointId' => $endpoint->id]);
        $curl = $component->instance()->curl;

        $this->assertStringContainsString('https://curl-target.test/', $curl);
    }
}
