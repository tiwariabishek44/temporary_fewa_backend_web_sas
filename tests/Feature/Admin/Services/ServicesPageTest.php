<?php

namespace Tests\Feature\Admin\Services;

use App\Livewire\Admin\Services\ServicesPage;
use App\Models\AdminUser;
use App\Models\Permission;
use Illuminate\Support\Facades\Event;
use Livewire\Livewire;
use Stancl\Tenancy\Events\TenantCreated;
use Stancl\Tenancy\Events\TenantDeleted;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class ServicesPageTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Event::fake([TenantCreated::class, TenantDeleted::class]);
    }

    public function test_admin_with_services_manage_permission_sees_add_service_button(): void
    {
        // Admin needs services.view (mount gate) AND services.manage (button gate).
        $admin = $this->makeAdminWithPermissions(['services.view', 'services.manage']);

        Livewire::actingAs($admin, 'admin')
            ->test(ServicesPage::class)
            ->assertSee(__('services.add_service'));
    }

    public function test_admin_without_services_manage_permission_does_not_see_add_service_button(): void
    {
        // Admin has services.view (passes mount) but NOT services.manage (button hidden).
        $admin = $this->makeAdminWithPermissions(['services.view']);

        Livewire::actingAs($admin, 'admin')
            ->test(ServicesPage::class)
            ->assertDontSee(__('services.add_service'));
    }

    /** @param string[] $permissionNames */
    private function makeAdminWithPermissions(array $permissionNames): AdminUser
    {
        $admin = AdminUser::factory()->create();

        foreach ($permissionNames as $permissionName) {
            $permission = Permission::query()->firstOrCreate(
                ['name' => $permissionName],
                [
                    'display_name' => ucfirst(str_replace(['.', '_'], ' ', $permissionName)),
                    'group' => 'services',
                ],
            );
            $admin->permissions()->syncWithoutDetaching([$permission->id]);
        }

        return $admin;
    }
}
