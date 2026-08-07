<?php

namespace Tests\Feature\Superadmin\Apis;

use App\Livewire\Superadmin\System\Apis\Tabs\DocsTab;
use App\Models\SuperadminUser;
use App\Models\ApiEndpoint;
use App\Models\ApiEndpointFixture;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class DocsTabTest extends TestCase
{
    use RefreshDatabase;

    public function test_renders_description_and_pinned_2xx_fixture(): void
    {
        $admin = SuperadminUser::create(['name' => 'Tester', 'email' => 'tester+'.uniqid().'@fewaoms.test', 'password' => bcrypt('x'), 'is_active' => true]);
        $this->actingAs($admin, 'superadmin');

        $endpoint = ApiEndpoint::create([
            'method' => 'GET',
            'uri' => 'api/v1/members',
            'tag' => 'Members',
            'middleware' => [],
            'auth_required' => true,
            'path_params' => [],
            'last_synced_at' => now(),
            'description' => 'Returns the members list.',
            'request_rules' => ['per_page' => ['integer', 'max:100']],
        ]);

        ApiEndpointFixture::create([
            'api_endpoint_id' => $endpoint->id,
            'name' => 'success',
            'response_status' => 200,
            'response_headers' => [],
            'response_body' => '{"data":[]}',
        ]);

        // Disable Livewire's stripInitialData for the JSON body assertion:
        // wire:effects="[]" causes str_replace('[]', '', $html) to strip
        // every '[]' in the page, including the JSON array in the rendered
        // <pre> response body.
        Livewire::test(DocsTab::class, ['endpointId' => $endpoint->id])
            ->assertSee('Returns the members list.')
            ->assertSee('per_page')
            ->assertSee('"data": []', escape: true, stripInitialData: false);
    }

    public function test_admin_can_save_description_edit(): void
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

        Livewire::test(DocsTab::class, ['endpointId' => $endpoint->id])
            ->call('toggleEdit')
            ->set('draft', "## Notes\nNew description.")
            ->call('save')
            ->assertSet('editing', false);

        $this->assertSame("## Notes\nNew description.", $endpoint->fresh()->description);
    }

    public function test_renders_error_fixtures_grouped_by_status(): void
    {
        $admin = SuperadminUser::create(['name' => 'Tester', 'email' => 'tester+'.uniqid().'@fewaoms.test', 'password' => bcrypt('x'), 'is_active' => true]);
        $this->actingAs($admin, 'superadmin');

        $endpoint = ApiEndpoint::create([
            'method' => 'POST',
            'uri' => 'api/v1/members',
            'tag' => 'Members',
            'middleware' => [],
            'auth_required' => true,
            'path_params' => [],
            'last_synced_at' => now(),
        ]);

        ApiEndpointFixture::create([
            'api_endpoint_id' => $endpoint->id,
            'name' => 'validation_error',
            'response_status' => 422,
            'response_headers' => [],
            'response_body' => '{"message":"Invalid"}',
        ]);

        Livewire::test(DocsTab::class, ['endpointId' => $endpoint->id])
            ->assertSee('422')
            ->assertSee('validation_error');
    }
}
