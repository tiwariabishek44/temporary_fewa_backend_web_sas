<?php

namespace Tests\Feature\Modules\SavingSchemes;

use App\Livewire\Admin\SavingSchemes\SavingSchemesPage;
use App\Models\AdminUser;
use App\Models\Permission;
use Illuminate\Support\Facades\Event;
use Livewire\Livewire;
use Stancl\Tenancy\Events\TenantCreated;
use Stancl\Tenancy\Events\TenantDeleted;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class AdminPageTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Event::fake([TenantCreated::class, TenantDeleted::class]);
    }

    public function test_default_tab_is_schemes(): void
    {
        $this->actingAsAdminWithPermissions(['saving_schemes.view']);

        Livewire::test(SavingSchemesPage::class)->assertSet('tab', 'schemes');
    }

    public function test_switch_tab_to_categories(): void
    {
        $this->actingAsAdminWithPermissions(['saving_schemes.view']);

        Livewire::test(SavingSchemesPage::class)
            ->call('switchTab', 'categories')
            ->assertSet('tab', 'categories');
    }

    public function test_invalid_tab_ignored(): void
    {
        $this->actingAsAdminWithPermissions(['saving_schemes.view']);

        Livewire::test(SavingSchemesPage::class)
            ->call('switchTab', 'nope')
            ->assertSet('tab', 'schemes');
    }

    public function test_admin_without_permission_gets_403(): void
    {
        $admin = AdminUser::factory()->create();
        session()->start();
        $this->actingAs($admin, 'admin');

        $component = new SavingSchemesPage;
        try {
            $component->mount(null);
            $this->fail('Expected 403');
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }
    }

    /** @param list<string> $permissions */
    private function actingAsAdminWithPermissions(array $permissions): AdminUser
    {
        $admin = AdminUser::factory()->create();
        foreach ($permissions as $name) {
            $permission = Permission::query()->firstOrCreate(
                ['name' => $name],
                ['display_name' => ucfirst(str_replace(['.', '_'], ' ', $name)), 'group' => 'saving_schemes'],
            );
            $admin->permissions()->syncWithoutDetaching([$permission->id]);
        }
        session()->start();
        $this->actingAs($admin, 'admin');

        return $admin;
    }
}
