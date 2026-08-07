<?php

namespace Tests\Feature\Activities;

use App\Models\Activity;
use App\Models\ActivityCategory;
use App\Models\ActivityMember;
use App\Models\ActivityPhoto;
use App\Models\File;
use App\Models\Member;
use App\Models\User;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class ActivityModelTest extends TestCase
{
    use RefreshDatabase;

    public function test_activity_relations_scopes_and_display_title(): void
    {
        $cat = ActivityCategory::create(['name_en' => 'Events', 'slug' => 'events', 'sort_order' => 1, 'is_active' => true]);
        $banner = File::create(['disk' => 'public', 'path' => 'uploads/activity_banner/b.jpg', 'original_name' => 'b.jpg', 'mime_type' => 'image/jpeg', 'size' => 10, 'scope' => 'public', 'collection' => 'activity_banner']);

        $a = Activity::create([
            'activity_category_id' => $cat->id, 'title_en' => 'Blood Drive', 'slug' => 'blood-drive',
            'description_en' => 'A community blood drive.', 'event_date' => '2026-06-01',
            'banner_file_id' => $banner->id, 'is_published' => true, 'sort_order' => 0,
        ]);
        $photoFile = File::create(['disk' => 'public', 'path' => 'uploads/activity_photo/p.jpg', 'original_name' => 'p.jpg', 'mime_type' => 'image/jpeg', 'size' => 10, 'scope' => 'public', 'collection' => 'activity_photo']);
        ActivityPhoto::create(['activity_id' => $a->id, 'file_id' => $photoFile->id, 'caption_en' => 'On site', 'sort_order' => 0]);

        $this->assertSame($cat->id, $a->category->id);
        $this->assertSame($banner->id, $a->banner->id);
        $this->assertCount(1, $a->photos);
        $this->assertSame('Blood Drive', $a->displayTitle());
        $this->assertTrue(Activity::published()->whereKey($a->id)->exists());
    }

    public function test_member_tag_display_name_resolves_user_or_free_text(): void
    {
        $a = Activity::create(['title_en' => 'Cleanup', 'slug' => 'cleanup', 'is_published' => false]);
        $user = User::factory()->create(['name' => 'Sita Rai']);
        $member = Member::factory()->create(['user_id' => $user->id]);

        $linked = ActivityMember::create(['activity_id' => $a->id, 'member_id' => $member->id, 'sort_order' => 0]);
        $freeText = ActivityMember::create(['activity_id' => $a->id, 'name' => 'Guest Volunteer', 'sort_order' => 1]);

        $this->assertSame('Sita Rai', $linked->fresh()->load('member.user')->displayName());
        $this->assertSame('Guest Volunteer', $freeText->displayName());
    }
}
