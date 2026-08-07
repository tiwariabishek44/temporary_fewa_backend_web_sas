<?php

namespace Tests\Feature\Superadmin\Apis;

use App\Livewire\Superadmin\System\Apis\Tabs\HistoryTab;
use App\Models\SuperadminUser;
use App\Models\ApiEndpoint;
use App\Models\ApiEndpointFixture;
use App\Models\ApiEndpointRun;
use Tests\Concerns\RefreshTwoDatabases;
use Livewire\Livewire;
use Tests\TestCase;

class HistoryTabTest extends TestCase
{
    use RefreshTwoDatabases;

    public function test_lists_runs_and_can_pin(): void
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
            'run_as' => 'staff',
            'request_method' => 'GET',
            'request_uri' => 'https://test.fewaoms.com/api/v1/x',
            'request_headers' => [],
            'response_status' => 200,
            'response_headers' => [],
            'response_body' => '{}',
            'response_size_bytes' => 2,
            'duration_ms' => 5,
        ]);

        Livewire::test(HistoryTab::class, ['endpointId' => $endpoint->id])
            ->assertSee('200')
            ->call('togglePin', $run->id);

        $this->assertTrue($run->fresh()->pinned);
    }

    public function test_expand_toggles_detail_row(): void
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
            'run_as' => 'staff',
            'request_method' => 'GET',
            'request_uri' => 'https://test.fewaoms.com/api/v1/x',
            'request_headers' => [],
            'response_status' => 200,
            'response_headers' => [],
            'response_body' => '{}',
            'response_size_bytes' => 2,
            'duration_ms' => 5,
        ]);

        Livewire::test(HistoryTab::class, ['endpointId' => $endpoint->id])
            ->call('expand', $run->id)
            ->assertSet('expandedId', $run->id)
            ->call('expand', $run->id)
            ->assertSet('expandedId', null);
    }

    public function test_promote_to_fixture_creates_fixture_with_run_provenance(): void
    {
        $admin = SuperadminUser::create(['name' => 'Tester', 'email' => 'tester+'.uniqid().'@fewaoms.test', 'password' => bcrypt('x'), 'is_active' => true]);
        $this->actingAs($admin, 'superadmin');

        $endpoint = ApiEndpoint::create([
            'method' => 'POST',
            'uri' => 'api/v1/x',
            'tag' => 'X',
            'middleware' => [],
            'auth_required' => false,
            'path_params' => [],
            'last_synced_at' => now(),
        ]);

        $run = ApiEndpointRun::create([
            'api_endpoint_id' => $endpoint->id,
            'run_as' => 'staff',
            'request_method' => 'POST',
            'request_uri' => 'https://test.fewaoms.com/api/v1/x',
            'request_headers' => [],
            'request_body' => '{"name":"x"}',
            'response_status' => 201,
            'response_headers' => ['content-type' => 'application/json'],
            'response_body' => '{"id":1}',
            'response_size_bytes' => 8,
            'duration_ms' => 12,
        ]);

        Livewire::test(HistoryTab::class, ['endpointId' => $endpoint->id])
            ->call('promoteToFixture', $run->id, 'created_basic');

        $fx = ApiEndpointFixture::first();
        $this->assertNotNull($fx);
        $this->assertSame('created_basic', $fx->name);
        $this->assertSame($run->id, $fx->pinned_from_run_id);
        $this->assertSame(201, $fx->response_status);
    }
}
