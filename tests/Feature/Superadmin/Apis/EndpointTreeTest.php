<?php

namespace Tests\Feature\Superadmin\Apis;

use App\Livewire\Superadmin\System\Apis\EndpointTree;
use App\Models\SuperadminUser;
use App\Models\ApiEndpoint;
use Tests\Concerns\RefreshTwoDatabases;
use Livewire\Livewire;
use Tests\TestCase;

class EndpointTreeTest extends TestCase
{
    use RefreshTwoDatabases;

    public function test_lists_endpoints_grouped_by_tag_and_supports_search(): void
    {
        $admin = SuperadminUser::create(['name' => 'Tester', 'email' => 'tester+'.uniqid().'@fewaoms.test', 'password' => bcrypt('x'), 'is_active' => true]);
        $this->actingAs($admin, 'superadmin');

        ApiEndpoint::create([
            'method' => 'GET',
            'uri' => 'api/v1/members',
            'tag' => 'Members',
            'middleware' => [],
            'auth_required' => true,
            'path_params' => [],
            'last_synced_at' => now(),
        ]);

        ApiEndpoint::create([
            'method' => 'POST',
            'uri' => 'api/v1/notifications',
            'tag' => 'Notifications',
            'middleware' => [],
            'auth_required' => true,
            'path_params' => [],
            'last_synced_at' => now(),
        ]);

        Livewire::test(EndpointTree::class)
            ->assertSee('Members')
            ->assertSee('Notifications')
            ->set('search', 'notif')
            ->assertSee('Notifications')
            ->assertDontSee('api/v1/members');
    }

    public function test_dispatches_select_event_on_click(): void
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

        Livewire::test(EndpointTree::class)
            ->call('select', $endpoint->id)
            ->assertSet('selectedId', $endpoint->id)
            ->assertDispatched('endpoint-selected', id: $endpoint->id);
    }

    public function test_toggle_group_collapses_and_expands_a_tag(): void
    {
        $admin = SuperadminUser::create(['name' => 'Tester', 'email' => 'tester+'.uniqid().'@fewaoms.test', 'password' => bcrypt('x'), 'is_active' => true]);
        $this->actingAs($admin, 'superadmin');

        ApiEndpoint::create([
            'method' => 'GET',
            'uri' => 'api/v1/things',
            'tag' => 'Things',
            'middleware' => [],
            'auth_required' => false,
            'path_params' => [],
            'last_synced_at' => now(),
        ]);

        $component = Livewire::test(EndpointTree::class)
            ->assertSee('api/v1/things')
            ->call('toggleGroup', 'Things')
            ->assertDontSee('api/v1/things')
            ->call('toggleGroup', 'Things')
            ->assertSee('api/v1/things');
    }

    public function test_empty_state_renders_when_no_endpoints(): void
    {
        $admin = SuperadminUser::create(['name' => 'Tester', 'email' => 'tester+'.uniqid().'@fewaoms.test', 'password' => bcrypt('x'), 'is_active' => true]);
        $this->actingAs($admin, 'superadmin');

        Livewire::test(EndpointTree::class)
            ->assertSee('No endpoints registered yet')
            ->assertSee('Sync now');
    }
}
