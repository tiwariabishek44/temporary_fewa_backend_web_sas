<?php

namespace Tests\Feature\Superadmin\Apis;

use App\Livewire\Superadmin\System\Apis\ApisPage;
use App\Models\SuperadminUser;
use Tests\Concerns\RefreshTwoDatabases;
use Livewire\Livewire;
use Tests\TestCase;

class ApisPageRouteTest extends TestCase
{
    use RefreshTwoDatabases;

    public function test_superadmin_can_view_apis_page(): void
    {
        $admin = SuperadminUser::create(['name' => 'Tester', 'email' => 'tester+'.uniqid().'@fewaoms.test', 'password' => bcrypt('x'), 'is_active' => true]);
        $this->actingAs($admin, 'superadmin');

        $response = $this->get('/superadmin/system/apis');

        $response->assertOk();
        $response->assertSee('API Tester');
    }

    public function test_unauthenticated_redirected_to_superadmin_login(): void
    {
        $this->get('/superadmin/system/apis')
            ->assertRedirect('/superadmin/login');
    }

    public function test_apis_page_renders_placeholder_when_no_endpoint_selected(): void
    {
        $admin = SuperadminUser::create(['name' => 'Tester', 'email' => 'tester+'.uniqid().'@fewaoms.test', 'password' => bcrypt('x'), 'is_active' => true]);
        $this->actingAs($admin, 'superadmin');

        Livewire::test(ApisPage::class)
            ->assertSee('Pick an endpoint from the left');
    }

    public function test_set_tab_normalises_invalid_values_to_docs(): void
    {
        $admin = SuperadminUser::create(['name' => 'Tester', 'email' => 'tester+'.uniqid().'@fewaoms.test', 'password' => bcrypt('x'), 'is_active' => true]);
        $this->actingAs($admin, 'superadmin');

        Livewire::test(ApisPage::class)
            ->set('tab', 'docs')
            ->call('setTab', 'bogus')
            ->assertSet('tab', 'docs');
    }
}
