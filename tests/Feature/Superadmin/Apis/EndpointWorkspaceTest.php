<?php

namespace Tests\Feature\Superadmin\Apis;

use App\Livewire\Superadmin\System\Apis\EndpointWorkspace;
use App\Models\ApiEndpoint;
use App\Models\SuperadminUser;
use App\Models\Tenant;
use Tests\Concerns\RefreshTwoDatabases;
use Livewire\Livewire;
use Tests\TestCase;

class EndpointWorkspaceTest extends TestCase
{
    use RefreshTwoDatabases;

    protected function setUp(): void
    {
        parent::setUp();
        // TryItTab and TokensTab call TargetTenantResolver::current() on every
        // boot/mount, even when not the active tab. Provide a tenant so the
        // resolver's fallback chain has something to return.
        $tenant = Tenant::create([
            'id' => 'workspace-test-tenant',
            'name' => 'Workspace Test',
            'slug' => 'workspace-test',
            'status' => 'active',
            'is_system' => true,
            'admin_email' => 'admin@workspace-test.test',
            'admin_name' => 'Admin',
        ]);
        $tenant->domains()->create(['domain' => 'workspace-test.fewaoms.com']);
    }

    public function test_renders_sticky_header_and_tabs(): void
    {
        $admin = SuperadminUser::create(['name' => 'Tester', 'email' => 'tester+'.uniqid().'@fewaoms.test', 'password' => bcrypt('x'), 'is_active' => true]);
        $this->actingAs($admin, 'superadmin');

        $endpoint = ApiEndpoint::create([
            'method' => 'GET',
            'uri' => 'api/v1/members',
            'tag' => 'Members',
            'middleware' => ['auth:sanctum'],
            'auth_required' => true,
            'path_params' => [],
            'last_synced_at' => now(),
        ]);

        Livewire::test(EndpointWorkspace::class, ['endpointId' => $endpoint->id, 'tab' => 'docs'])
            ->assertSeeHtml('GET')
            ->assertSee('api/v1/members')
            ->assertSeeText('Auth required')
            ->assertSeeText('Docs')
            ->assertSeeText('Try It')
            ->assertSeeText('History')
            ->assertSeeText('Fixtures');
    }

    public function test_switching_tab_updates_state(): void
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

        Livewire::test(EndpointWorkspace::class, ['endpointId' => $endpoint->id, 'tab' => 'docs'])
            ->call('setTab', 'try')
            ->assertSet('tab', 'try')
            ->call('setTab', 'history')
            ->assertSet('tab', 'history')
            ->call('setTab', 'fixtures')
            ->assertSet('tab', 'fixtures');
    }

    public function test_set_tab_rejects_unknown_values(): void
    {
        $admin = SuperadminUser::create(['name' => 'Tester', 'email' => 'tester+'.uniqid().'@fewaoms.test', 'password' => bcrypt('x'), 'is_active' => true]);
        $this->actingAs($admin, 'superadmin');

        $endpoint = ApiEndpoint::create([
            'method' => 'GET',
            'uri' => 'api/v1/y',
            'tag' => 'Y',
            'middleware' => [],
            'auth_required' => false,
            'path_params' => [],
            'last_synced_at' => now(),
        ]);

        Livewire::test(EndpointWorkspace::class, ['endpointId' => $endpoint->id, 'tab' => 'docs'])
            ->call('setTab', 'bogus')
            ->assertSet('tab', 'docs');
    }

    public function test_mount_normalises_invalid_tab_to_docs(): void
    {
        $admin = SuperadminUser::create(['name' => 'Tester', 'email' => 'tester+'.uniqid().'@fewaoms.test', 'password' => bcrypt('x'), 'is_active' => true]);
        $this->actingAs($admin, 'superadmin');

        $endpoint = ApiEndpoint::create([
            'method' => 'GET',
            'uri' => 'api/v1/z',
            'tag' => 'Z',
            'middleware' => [],
            'auth_required' => false,
            'path_params' => [],
            'last_synced_at' => now(),
        ]);

        Livewire::test(EndpointWorkspace::class, ['endpointId' => $endpoint->id, 'tab' => 'invalid'])
            ->assertSet('tab', 'docs');
    }

    public function test_orphaned_endpoint_renders_orphaned_badge(): void
    {
        $admin = SuperadminUser::create(['name' => 'Tester', 'email' => 'tester+'.uniqid().'@fewaoms.test', 'password' => bcrypt('x'), 'is_active' => true]);
        $this->actingAs($admin, 'superadmin');

        $endpoint = ApiEndpoint::create([
            'method' => 'GET',
            'uri' => 'api/v1/old',
            'tag' => 'Legacy',
            'middleware' => [],
            'auth_required' => false,
            'is_orphaned' => true,
            'path_params' => [],
            'last_synced_at' => now(),
        ]);

        Livewire::test(EndpointWorkspace::class, ['endpointId' => $endpoint->id])
            ->assertSeeText('Orphaned');
    }
}
