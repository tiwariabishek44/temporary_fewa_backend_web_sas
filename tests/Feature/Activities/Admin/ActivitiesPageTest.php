<?php

namespace Tests\Feature\Activities\Admin;

use App\Livewire\Admin\Activities\ActivitiesPage;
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

class ActivitiesPageTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Event::fake([TenantCreated::class, TenantDeleted::class]);
    }

    public function test_admin_with_view_permission_sees_activities_list(): void
    {
        $this->actingAsAdminWithPermissions(['activities.view']);

        $activity = Activity::create([
            'title_en' => 'Blood Drive',
            'slug' => 'blood-drive',
            'is_published' => true,
        ]);

        Livewire::test(ActivitiesPage::class)
            ->assertOk()
            ->assertSee('Blood Drive');
    }

    public function test_admin_without_view_permission_gets_403(): void
    {
        $admin = AdminUser::factory()->create();
        session()->start();
        $this->actingAs($admin, 'admin');

        $component = new ActivitiesPage;

        try {
            $component->mount();
            $this->fail('Expected mount() to abort with 403.');
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }
    }

    public function test_filter_by_category_shows_only_matching_activities(): void
    {
        $this->actingAsAdminWithPermissions(['activities.view']);

        $cat = ActivityCategory::create(['name_en' => 'Events', 'slug' => 'events', 'sort_order' => 1, 'is_active' => true]);
        $other = ActivityCategory::create(['name_en' => 'Workshops', 'slug' => 'workshops', 'sort_order' => 2, 'is_active' => true]);

        Activity::create(['title_en' => 'Health Camp', 'slug' => 'health-camp', 'activity_category_id' => $cat->id, 'is_published' => true]);
        Activity::create(['title_en' => 'Coding Workshop', 'slug' => 'coding-workshop', 'activity_category_id' => $other->id, 'is_published' => true]);

        Livewire::test(ActivitiesPage::class)
            ->set('categoryFilter', $cat->id)
            ->assertSee('Health Camp')
            ->assertDontSee('Coding Workshop');
    }

    public function test_publish_toggle_requires_manage_permission(): void
    {
        $this->actingAsAdminWithPermissions(['activities.view']); // no manage

        $activity = Activity::create([
            'title_en' => 'Draft Activity',
            'slug' => 'draft-activity',
            'is_published' => false,
        ]);

        Livewire::test(ActivitiesPage::class)
            ->call('togglePublished', $activity->id)
            ->assertForbidden();
    }

    public function test_publish_toggle_works_with_manage_permission(): void
    {
        $this->actingAsAdminWithPermissions(['activities.view', 'activities.manage']);

        $activity = Activity::create([
            'title_en' => 'Draft Activity',
            'slug' => 'draft-activity',
            'is_published' => false,
        ]);

        Livewire::test(ActivitiesPage::class)
            ->call('togglePublished', $activity->id);

        $this->assertTrue((bool) $activity->fresh()->is_published);
    }

    public function test_delete_requires_manage_permission(): void
    {
        $this->actingAsAdminWithPermissions(['activities.view']); // no manage

        $activity = Activity::create([
            'title_en' => 'Activity to Delete',
            'slug' => 'activity-to-delete',
            'is_published' => false,
        ]);

        Livewire::test(ActivitiesPage::class)
            ->call('delete', $activity->id)
            ->assertForbidden();

        $this->assertDatabaseHas('activities', ['id' => $activity->id]);
    }

    public function test_delete_works_with_manage_permission(): void
    {
        $this->actingAsAdminWithPermissions(['activities.view', 'activities.manage']);

        $activity = Activity::create([
            'title_en' => 'Activity to Delete',
            'slug' => 'activity-to-delete',
            'is_published' => false,
        ]);

        Livewire::test(ActivitiesPage::class)
            ->call('delete', $activity->id);

        $this->assertDatabaseMissing('activities', ['id' => $activity->id]);
    }

    /** @param list<string> $permissions */
    private function actingAsAdminWithPermissions(array $permissions): AdminUser
    {
        $admin = AdminUser::factory()->create();

        foreach ($permissions as $permissionName) {
            $permission = Permission::query()->firstOrCreate(
                ['name' => $permissionName],
                [
                    'display_name' => ucfirst(str_replace(['.', '_'], ' ', $permissionName)),
                    'group' => 'activities',
                ],
            );

            $admin->permissions()->syncWithoutDetaching([$permission->id]);
        }

        session()->start();
        $this->actingAs($admin, 'admin');

        return $admin;
    }
}
