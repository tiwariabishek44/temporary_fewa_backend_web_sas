<?php

namespace Tests\Feature\Admin\Services;

use App\Livewire\Admin\Services\CategoriesPage;
use App\Models\AdminUser;
use App\Models\Permission;
use App\Models\Service;
use App\Models\ServiceCategory;
use Illuminate\Support\Facades\Event;
use Livewire\Livewire;
use Stancl\Tenancy\Events\TenantCreated;
use Stancl\Tenancy\Events\TenantDeleted;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class CategoriesPageTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Event::fake([TenantCreated::class, TenantDeleted::class]);
    }

    public function test_creating_a_category_persists_it(): void
    {
        $this->actingAsAdminWithPermission('services.categories.manage');

        Livewire::test(CategoriesPage::class)
            ->call('openCreate')
            ->set('name_en', 'General Services')
            ->set('name_ne', 'सामान्य सेवाहरू')
            ->call('save');

        $this->assertDatabaseHas('service_categories', [
            'name_en' => 'General Services',
            'name_ne' => 'सामान्य सेवाहरू',
        ]);
    }

    public function test_deleting_a_category_nulls_services_fk(): void
    {
        $this->actingAsAdminWithPermission('services.categories.manage');

        $category = ServiceCategory::create([
            'name_en'    => 'Health Services',
            'name_ne'    => null,
            'is_active'  => true,
            'sort_order' => 10,
        ]);

        $service = Service::create([
            'service_category_id' => $category->id,
            'is_active'           => true,
            'sort_order'          => 10,
        ]);

        Livewire::test(CategoriesPage::class)
            ->call('confirmDelete', $category->id)
            ->call('delete');

        // Category must be gone
        $this->assertDatabaseMissing('service_categories', ['id' => $category->id]);

        // Service must still exist with a null FK
        $this->assertDatabaseHas('services', [
            'id'                  => $service->id,
            'service_category_id' => null,
        ]);
    }

    private function actingAsAdminWithPermission(string $permissionName): AdminUser
    {
        $admin = AdminUser::factory()->create();

        $permission = Permission::query()->firstOrCreate(
            ['name' => $permissionName],
            [
                'display_name' => ucfirst(str_replace(['.', '_'], ' ', $permissionName)),
                'group'        => 'services',
            ],
        );

        $admin->permissions()->syncWithoutDetaching([$permission->id]);

        session()->start();
        $this->actingAs($admin, 'admin');

        return $admin;
    }
}
