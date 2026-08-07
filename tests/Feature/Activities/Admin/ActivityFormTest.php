<?php

namespace Tests\Feature\Activities\Admin;

use App\Livewire\Admin\Activities\ActivityForm;
use App\Models\Activity;
use App\Models\ActivityCategory;
use App\Models\AdminUser;
use App\Models\Member;
use App\Models\Permission;
use App\Models\User;
use Illuminate\Support\Facades\Event;
use Livewire\Livewire;
use Stancl\Tenancy\Events\TenantCreated;
use Stancl\Tenancy\Events\TenantDeleted;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class ActivityFormTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Event::fake([TenantCreated::class, TenantDeleted::class]);
    }

    public function test_mount_with_no_id_renders_create_form(): void
    {
        $this->actingAsAdminWithPermission('activities.manage');

        Livewire::test(ActivityForm::class)
            ->assertOk()
            ->assertSet('activityId', null);
    }

    public function test_mount_with_existing_id_populates_fields(): void
    {
        $this->actingAsAdminWithPermission('activities.manage');

        $cat = ActivityCategory::create(['name_en' => 'Events', 'slug' => 'events', 'sort_order' => 1, 'is_active' => true]);

        $activity = Activity::create([
            'title_en' => 'Blood Drive',
            'title_ne' => 'रक्तदान',
            'slug' => 'blood-drive',
            'description_en' => 'Community blood drive event.',
            'event_date' => '2026-05-01',
            'activity_category_id' => $cat->id,
            'is_published' => true,
        ]);

        Livewire::test(ActivityForm::class, ['activityId' => $activity->id])
            ->assertSet('activityId', $activity->id)
            ->assertSet('title_en', 'Blood Drive')
            ->assertSet('title_ne', 'रक्तदान')
            ->assertSet('activity_category_id', $cat->id)
            ->assertSet('is_published', true);
    }

    public function test_save_creates_new_activity(): void
    {
        $this->actingAsAdminWithPermission('activities.manage');

        Livewire::test(ActivityForm::class)
            ->set('title_en', 'Cleanup Drive')
            ->set('description_en', 'Community cleanup event')
            ->set('is_published', false)
            ->call('save');

        $this->assertDatabaseHas('activities', ['title_en' => 'Cleanup Drive']);
    }

    public function test_save_updates_existing_activity(): void
    {
        $this->actingAsAdminWithPermission('activities.manage');

        $activity = Activity::create([
            'title_en' => 'Original Title',
            'slug' => 'original-title',
            'is_published' => false,
        ]);

        Livewire::test(ActivityForm::class, ['activityId' => $activity->id])
            ->set('title_en', 'Updated Title')
            ->call('save');

        $this->assertDatabaseHas('activities', [
            'id' => $activity->id,
            'title_en' => 'Updated Title',
        ]);
    }

    public function test_save_requires_title_en(): void
    {
        $this->actingAsAdminWithPermission('activities.manage');

        Livewire::test(ActivityForm::class)
            ->set('title_en', '')
            ->call('save')
            ->assertHasErrors(['title_en']);
    }

    public function test_save_requires_manage_permission(): void
    {
        $admin = AdminUser::factory()->create();
        session()->start();
        $this->actingAs($admin, 'admin');

        $component = new ActivityForm;

        try {
            $component->mount();
            $this->fail('Expected mount() to abort with 403.');
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }
    }

    public function test_save_with_free_text_member_tag(): void
    {
        $this->actingAsAdminWithPermission('activities.manage');

        Livewire::test(ActivityForm::class)
            ->set('title_en', 'Community Gathering')
            ->set('tags', [['member_id' => null, 'name' => 'Guest Speaker', 'sort_order' => 0]])
            ->call('save');

        $activity = Activity::where('title_en', 'Community Gathering')->first();
        $this->assertNotNull($activity);
        $this->assertCount(1, $activity->members);
        $this->assertSame('Guest Speaker', $activity->members->first()->displayName());
    }

    public function test_save_with_linked_member_tag(): void
    {
        $this->actingAsAdminWithPermission('activities.manage');

        $user = User::factory()->create(['name' => 'Sita Rai']);
        $member = Member::factory()->create(['user_id' => $user->id]);

        Livewire::test(ActivityForm::class)
            ->set('title_en', 'Health Camp')
            ->set('tags', [['member_id' => $member->id, 'name' => '', 'sort_order' => 0]])
            ->call('save');

        $activity = Activity::where('title_en', 'Health Camp')->first();
        $this->assertNotNull($activity);
        $this->assertCount(1, $activity->members);
        $this->assertSame('Sita Rai', $activity->members->first()->load('member.user')->displayName());
    }

    public function test_select_member_via_ui_path_adds_and_persists_linked_tag(): void
    {
        // Exercises the REAL UI path: search → selectMember(id) → save.
        // Does NOT set $tags directly (which would bypass the off-by-one bug
        // the dropdown previously had).
        $this->actingAsAdminWithPermission('activities.manage');

        $user = User::factory()->create(['name' => 'Sita Rai']);
        $member = Member::factory()->create(['user_id' => $user->id]);

        Livewire::test(ActivityForm::class)
            ->set('title_en', 'Member Drive')
            ->set('memberSearch', 'Sita')
            ->call('selectMember', $member->id)
            ->assertSet('tags.0.member_id', $member->id)
            ->assertSet('memberSearch', '')
            ->call('save');

        $activity = Activity::where('title_en', 'Member Drive')->first();
        $this->assertNotNull($activity);
        $this->assertCount(1, $activity->members);
        $this->assertSame($member->id, $activity->members->first()->member_id);
        $this->assertSame('Sita Rai', $activity->members->first()->load('member.user')->displayName());
    }

    public function test_move_tag_reorders_and_persists_sort_order(): void
    {
        $this->actingAsAdminWithPermission('activities.manage');

        Livewire::test(ActivityForm::class)
            ->set('title_en', 'Reorder Tags')
            ->set('tags', [
                ['member_id' => null, 'name' => 'Alpha', 'sort_order' => 0],
                ['member_id' => null, 'name' => 'Beta', 'sort_order' => 1],
            ])
            ->call('moveTag', 0, 1) // move Alpha down
            ->call('save');

        $activity = Activity::where('title_en', 'Reorder Tags')->first();
        $this->assertNotNull($activity);

        // members() is ordered by sort_order — Beta should now be first.
        $ordered = $activity->members->pluck('name')->all();
        $this->assertSame(['Beta', 'Alpha'], $ordered);
        $this->assertSame(0, (int) $activity->members->firstWhere('name', 'Beta')->sort_order);
        $this->assertSame(1, (int) $activity->members->firstWhere('name', 'Alpha')->sort_order);
    }

    public function test_move_gallery_row_reorders_and_persists_sort_order(): void
    {
        $this->actingAsAdminWithPermission('activities.manage');

        $file1 = \App\Models\File::create(['disk' => 'public', 'path' => 'uploads/activity_photo/a.jpg', 'original_name' => 'a.jpg', 'mime_type' => 'image/jpeg', 'size' => 1, 'scope' => 'public', 'collection' => 'activity_photo']);
        $file2 = \App\Models\File::create(['disk' => 'public', 'path' => 'uploads/activity_photo/b.jpg', 'original_name' => 'b.jpg', 'mime_type' => 'image/jpeg', 'size' => 1, 'scope' => 'public', 'collection' => 'activity_photo']);

        Livewire::test(ActivityForm::class)
            ->set('title_en', 'Reorder Gallery')
            ->set('galleryRows', [
                ['file_id' => $file1->id, 'caption_en' => 'First', 'caption_ne' => null, 'sort_order' => 0],
                ['file_id' => $file2->id, 'caption_en' => 'Second', 'caption_ne' => null, 'sort_order' => 1],
            ])
            ->call('moveGalleryRow', 0, 1) // move first photo down
            ->call('save');

        $activity = Activity::where('title_en', 'Reorder Gallery')->first();
        $this->assertNotNull($activity);

        // photos() is ordered by sort_order — file2 should now be first.
        $orderedFileIds = $activity->photos->pluck('file_id')->all();
        $this->assertSame([$file2->id, $file1->id], $orderedFileIds);
        $this->assertSame(0, (int) $activity->photos->firstWhere('file_id', $file2->id)->sort_order);
        $this->assertSame(1, (int) $activity->photos->firstWhere('file_id', $file1->id)->sort_order);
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
