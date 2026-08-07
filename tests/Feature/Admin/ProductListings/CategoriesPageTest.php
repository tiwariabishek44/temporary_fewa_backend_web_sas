<?php

namespace Tests\Feature\Admin\ProductListings;

use App\Livewire\Admin\ProductListings\CategoriesPage;
use App\Models\AdminUser;
use App\Models\Permission;
use App\Models\ProductCategory;
use Livewire\Livewire;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\Feature\Tenancy\CreatesTenant;
use Tests\TestCase;

class CategoriesPageTest extends TestCase
{
    use RefreshDatabase;
    use CreatesTenant;

    public function test_admin_can_create_category(): void
    {
        $this->actingAsAdminWithPermission('product_listings.categories.manage');

        Livewire::test(CategoriesPage::class)
            ->call('openCreate')
            ->set('name_en', 'Handmade')
            ->set('sort_order', 15)
            ->call('save')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('product_categories', ['name_en' => 'Handmade', 'sort_order' => 15]);
    }

    private function actingAsAdminWithPermission(string $name): AdminUser
    {
        $admin = AdminUser::factory()->create();
        $permission = Permission::query()->firstOrCreate(
            ['name' => $name],
            ['display_name' => ucfirst(str_replace(['.', '_'], ' ', $name)), 'group' => 'product_listings'],
        );
        $admin->permissions()->syncWithoutDetaching([$permission->id]);
        session()->start();
        $this->actingAs($admin, 'admin');

        return $admin;
    }
}
