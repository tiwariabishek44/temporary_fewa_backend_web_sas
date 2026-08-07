<?php

namespace Tests\Feature\Superadmin\Apis;

use App\Livewire\Superadmin\System\Apis\Tabs\FixturesTab;
use App\Models\SuperadminUser;
use App\Models\ApiEndpoint;
use App\Models\ApiEndpointFixture;
use Tests\Concerns\RefreshTwoDatabases;
use Livewire\Livewire;
use Tests\TestCase;

class FixturesTabTest extends TestCase
{
    use RefreshTwoDatabases;

    public function test_can_create_and_delete_fixture(): void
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

        Livewire::test(FixturesTab::class, ['endpointId' => $endpoint->id])
            ->set('newName', 'lapsed_membership')
            ->set('newStatus', 422)
            ->set('newBody', '{"errors":["Membership lapsed"]}')
            ->call('create')
            ->assertSee('lapsed_membership');

        $fixture = ApiEndpointFixture::first();
        $this->assertSame('lapsed_membership', $fixture->name);
        $this->assertSame(422, $fixture->response_status);

        Livewire::test(FixturesTab::class, ['endpointId' => $endpoint->id])
            ->call('delete', $fixture->id);

        $this->assertNull(ApiEndpointFixture::find($fixture->id));
    }

    public function test_create_validates_required_fields_and_json_body(): void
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

        Livewire::test(FixturesTab::class, ['endpointId' => $endpoint->id])
            ->set('newName', '')
            ->set('newBody', 'not json')
            ->call('create')
            ->assertHasErrors(['newName', 'newBody']);

        $this->assertSame(0, ApiEndpointFixture::count());
    }

    public function test_delete_scoped_to_endpoint(): void
    {
        $admin = SuperadminUser::create(['name' => 'Tester', 'email' => 'tester+'.uniqid().'@fewaoms.test', 'password' => bcrypt('x'), 'is_active' => true]);
        $this->actingAs($admin, 'superadmin');

        $a = ApiEndpoint::create([
            'method' => 'GET', 'uri' => 'api/v1/a',
            'tag' => 'A', 'middleware' => [], 'auth_required' => false,
            'path_params' => [], 'last_synced_at' => now(),
        ]);
        $b = ApiEndpoint::create([
            'method' => 'GET', 'uri' => 'api/v1/b',
            'tag' => 'B', 'middleware' => [], 'auth_required' => false,
            'path_params' => [], 'last_synced_at' => now(),
        ]);

        $fxB = ApiEndpointFixture::create([
            'api_endpoint_id' => $b->id,
            'name' => 'b_only',
            'response_status' => 200,
            'response_headers' => [],
            'response_body' => '{}',
        ]);

        // Try to delete fixture for endpoint B from FixturesTab mounted on A.
        Livewire::test(FixturesTab::class, ['endpointId' => $a->id])
            ->call('delete', $fxB->id);

        // Fixture B must still exist.
        $this->assertNotNull(ApiEndpointFixture::find($fxB->id));
    }
}
