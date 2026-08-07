<?php

namespace Tests\Feature\PriceList\Admin;

use App\Livewire\Admin\PriceList\CategoriesPage;
use App\Models\AdminUser;
use App\Models\Permission;
use App\Models\PriceCategory;
use App\Models\PriceItem;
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

    public function test_admin_with_categories_manage_permission_sees_list(): void
    {
        $this->actingAsAdminWithPermission('price_list.categories.manage');

        PriceCategory::create(['name_en' => 'Whisky', 'is_active' => true, 'sort_order' => 1]);

        Livewire::test(CategoriesPage::class)
            ->assertOk()
            ->assertSee('Whisky');
    }

    public function test_admin_without_permission_gets_403(): void
    {
        $admin = AdminUser::factory()->create();
        session()->start();
        $this->actingAs($admin, 'admin');

        $component = new CategoriesPage;

        try {
            $component->mount();
            $this->fail('Expected mount() to abort with 403.');
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }
    }

    public function test_can_create_a_category(): void
    {
        $this->actingAsAdminWithPermission('price_list.categories.manage');

        Livewire::test(CategoriesPage::class)
            ->call('openCreate')
            ->set('name_en', 'Rum')
            ->set('name_ne', 'रम')
            ->call('save');

        $this->assertDatabaseHas('price_categories', [
            'name_en' => 'Rum',
            'name_ne' => 'रम',
        ]);
    }

    public function test_can_edit_a_category(): void
    {
        $this->actingAsAdminWithPermission('price_list.categories.manage');

        $category = PriceCategory::create(['name_en' => 'Beer', 'is_active' => true, 'sort_order' => 5]);

        Livewire::test(CategoriesPage::class)
            ->call('openEdit', $category->id)
            ->set('name_en', 'Beer Updated')
            ->call('save');

        $this->assertDatabaseHas('price_categories', [
            'id'      => $category->id,
            'name_en' => 'Beer Updated',
        ]);
    }

    public function test_can_toggle_active_status(): void
    {
        $this->actingAsAdminWithPermission('price_list.categories.manage');

        $category = PriceCategory::create([
            'name_en'    => 'Vodka',
            'sort_order' => 10,
            'is_active'  => true,
        ]);

        Livewire::test(CategoriesPage::class)
            ->call('openEdit', $category->id)
            ->set('is_active', false)
            ->call('save');

        $this->assertFalse((bool) $category->fresh()->is_active);
    }

    public function test_can_reorder_categories(): void
    {
        $this->actingAsAdminWithPermission('price_list.categories.manage');

        $cat1 = PriceCategory::create(['name_en' => 'Alpha', 'sort_order' => 10, 'is_active' => true]);
        $cat2 = PriceCategory::create(['name_en' => 'Beta', 'sort_order' => 20, 'is_active' => true]);

        Livewire::test(CategoriesPage::class)
            ->call('moveDown', $cat1->id);

        // After moving cat1 down, cat1 should have a higher sort_order than cat2
        $this->assertGreaterThan(
            $cat2->fresh()->sort_order,
            $cat1->fresh()->sort_order,
        );
    }

    public function test_deleting_category_nulls_items_fk(): void
    {
        $this->actingAsAdminWithPermission('price_list.categories.manage');

        $category = PriceCategory::create([
            'name_en'    => 'To Delete',
            'sort_order' => 10,
            'is_active'  => true,
        ]);

        $item = PriceItem::create([
            'price_category_id' => $category->id,
            'name_en'           => 'Linked Item',
            'is_active'         => true,
            'sort_order'        => 0,
        ]);

        Livewire::test(CategoriesPage::class)
            ->call('confirmDelete', $category->id)
            ->call('delete');

        $this->assertDatabaseMissing('price_categories', ['id' => $category->id]);
        $this->assertDatabaseHas('price_items', ['id' => $item->id, 'price_category_id' => null]);
    }

    private function actingAsAdminWithPermission(string $permissionName): AdminUser
    {
        $admin = AdminUser::factory()->create();

        $permission = Permission::query()->firstOrCreate(
            ['name' => $permissionName],
            [
                'display_name' => ucfirst(str_replace(['.', '_'], ' ', $permissionName)),
                'group'        => 'price_list',
            ],
        );

        $admin->permissions()->syncWithoutDetaching([$permission->id]);

        session()->start();
        $this->actingAs($admin, 'admin');

        return $admin;
    }
}
