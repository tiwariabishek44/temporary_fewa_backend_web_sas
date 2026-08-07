<?php

namespace Tests\Feature\Activities\Admin;

use App\Livewire\Admin\Activities\CategoriesPage;
use App\Models\Activity;
use App\Models\ActivityCategory;
use App\Models\AdminUser;
use App\Models\Permission;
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
        $this->actingAsAdminWithPermission('activities.categories.manage');

        ActivityCategory::create(['name_en' => 'Events', 'slug' => 'events', 'sort_order' => 1, 'is_active' => true]);

        Livewire::test(CategoriesPage::class)
            ->assertOk()
            ->assertSee('Events');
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
        $this->actingAsAdminWithPermission('activities.categories.manage');

        Livewire::test(CategoriesPage::class)
            ->call('openCreate')
            ->set('name_en', 'Community Events')
            ->set('name_ne', 'सामुदायिक कार्यक्रमहरू')
            ->call('save');

        $this->assertDatabaseHas('activity_categories', [
            'name_en' => 'Community Events',
            'name_ne' => 'सामुदायिक कार्यक्रमहरू',
        ]);
    }

    public function test_can_toggle_active_status(): void
    {
        $this->actingAsAdminWithPermission('activities.categories.manage');

        $category = ActivityCategory::create([
            'name_en' => 'Workshops',
            'slug' => 'workshops',
            'sort_order' => 10,
            'is_active' => true,
        ]);

        Livewire::test(CategoriesPage::class)
            ->call('openEdit', $category->id)
            ->set('is_active', false)
            ->call('save');

        $this->assertFalse((bool) $category->fresh()->is_active);
    }

    public function test_can_reorder_categories(): void
    {
        $this->actingAsAdminWithPermission('activities.categories.manage');

        $cat1 = ActivityCategory::create(['name_en' => 'Alpha', 'slug' => 'alpha', 'sort_order' => 10, 'is_active' => true]);
        $cat2 = ActivityCategory::create(['name_en' => 'Beta', 'slug' => 'beta', 'sort_order' => 20, 'is_active' => true]);

        Livewire::test(CategoriesPage::class)
            ->call('moveDown', $cat1->id);

        // After moving cat1 down, cat1 should have a higher sort_order than cat2
        $this->assertGreaterThan(
            $cat2->fresh()->sort_order,
            $cat1->fresh()->sort_order,
        );
    }

    public function test_deleting_category_nulls_activities_fk(): void
    {
        $this->actingAsAdminWithPermission('activities.categories.manage');

        $category = ActivityCategory::create([
            'name_en' => 'To Delete',
            'slug' => 'to-delete',
            'sort_order' => 10,
            'is_active' => true,
        ]);

        $activity = Activity::create([
            'activity_category_id' => $category->id,
            'title_en' => 'Linked Activity',
            'slug' => 'linked-activity',
            'is_published' => false,
        ]);

        Livewire::test(CategoriesPage::class)
            ->call('confirmDelete', $category->id)
            ->call('delete');

        $this->assertDatabaseMissing('activity_categories', ['id' => $category->id]);
        $this->assertDatabaseHas('activities', ['id' => $activity->id, 'activity_category_id' => null]);
    }

    private function actingAsAdminWithPermission(string $permissionName): AdminUser
    {
        $admin = AdminUser::factory()->create();

        $permission = Permission::query()->firstOrCreate(
            ['name' => $permissionName],
            [
                'display_name' => ucfirst(str_replace(['.', '_'], ' ', $permissionName)),
                'group' => 'activities',
            ],
        );

        $admin->permissions()->syncWithoutDetaching([$permission->id]);

        session()->start();
        $this->actingAs($admin, 'admin');

        return $admin;
    }
}
