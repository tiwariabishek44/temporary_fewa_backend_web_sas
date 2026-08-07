<?php

namespace Tests\Feature\Livewire\Admin\Accounting;

use App\Livewire\Admin\Accounting\CategoryManager;
use App\Models\AccountingCategory;
use App\Models\AdminUser;
use App\Models\Permission;
use Database\Seeders\AccountingPermissionsSeeder;
use Database\Seeders\AccountingSystemCategoriesSeeder;
use Livewire\Livewire;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class CategoryManagerTest extends TestCase
{
    use RefreshDatabase;

    private function adminWithManage(): AdminUser
    {
        $this->seed(AccountingPermissionsSeeder::class);
        $admin = AdminUser::factory()->create(['is_active' => true]);
        $id = Permission::where('name', 'accounting.manage_categories')->value('id');
        $admin->permissions()->attach([$id]);

        return $admin;
    }

    public function test_renders_for_authorized_admin(): void
    {
        $admin = $this->adminWithManage();
        $this->seed(AccountingSystemCategoriesSeeder::class);

        Livewire::actingAs($admin, 'admin')
            ->test(CategoryManager::class)
            ->assertOk()
            ->assertSee('Membership Income');
    }

    public function test_creates_a_new_category(): void
    {
        $admin = $this->adminWithManage();

        Livewire::actingAs($admin, 'admin')
            ->test(CategoryManager::class)
            ->call('startCreate', 'income')
            ->set('name_en', 'Brand New Income')
            ->set('color', '#123456')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('accounting_categories', [
            'type' => 'income',
            'name_en' => 'Brand New Income',
            'is_system' => false,
        ]);
    }

    public function test_updates_existing_category(): void
    {
        $admin = $this->adminWithManage();
        $cat = AccountingCategory::factory()->income()->create(['name_en' => 'Old Name']);

        Livewire::actingAs($admin, 'admin')
            ->test(CategoryManager::class)
            ->call('startEdit', $cat->id)
            ->set('name_en', 'New Name')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertSame('New Name', $cat->fresh()->name_en);
    }

    public function test_protects_system_categories_from_deletion(): void
    {
        $admin = $this->adminWithManage();
        $this->seed(AccountingSystemCategoriesSeeder::class);

        $system = AccountingCategory::query()->where('is_system', true)->first();

        Livewire::actingAs($admin, 'admin')
            ->test(CategoryManager::class)
            ->call('delete', $system->id);

        $this->assertDatabaseHas('accounting_categories', ['id' => $system->id]);
    }

    public function test_reorders_via_move_down(): void
    {
        $admin = $this->adminWithManage();
        $a = AccountingCategory::factory()->income()->create(['order_index' => 10, 'name_en' => 'A']);
        $b = AccountingCategory::factory()->income()->create(['order_index' => 20, 'name_en' => 'B']);

        Livewire::actingAs($admin, 'admin')
            ->test(CategoryManager::class)
            ->call('moveDown', $a->id);

        $this->assertGreaterThan($b->fresh()->order_index, $a->fresh()->order_index);
    }

    public function test_toggles_active_state(): void
    {
        $admin = $this->adminWithManage();
        $cat = AccountingCategory::factory()->income()->create(['is_active' => true]);

        Livewire::actingAs($admin, 'admin')
            ->test(CategoryManager::class)
            ->call('toggleActive', $cat->id);

        $this->assertFalse((bool) $cat->fresh()->is_active);
    }

    public function test_denied_without_manage_permission(): void
    {
        $this->seed(AccountingPermissionsSeeder::class);
        $admin = AdminUser::factory()->create(['is_active' => true]);

        Livewire::actingAs($admin, 'admin')
            ->test(CategoryManager::class)
            ->assertForbidden();
    }
}
