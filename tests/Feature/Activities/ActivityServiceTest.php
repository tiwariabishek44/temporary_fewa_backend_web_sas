<?php

namespace Tests\Feature\Activities;

use App\Models\Activity;
use App\Models\ActivityMember;
use App\Models\File;
use App\Services\Activities\ActivityService;
use App\Support\Activities\ActivityMedia;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class ActivityServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_save_creates_activity_with_slug_photos_and_member_tags(): void
    {
        $banner = File::create(['disk' => 'public', 'path' => 'uploads/activity_banner/b.jpg', 'original_name' => 'b.jpg', 'mime_type' => 'image/jpeg', 'size' => 1, 'scope' => 'public', 'collection' => 'activity_banner']);
        $photo = File::create(['disk' => 'public', 'path' => 'uploads/activity_photo/p.jpg', 'original_name' => 'p.jpg', 'mime_type' => 'image/jpeg', 'size' => 1, 'scope' => 'public', 'collection' => 'activity_photo']);

        $activity = app(ActivityService::class)->save([
            'title_en' => 'Health Camp', 'title_ne' => null, 'description_en' => 'Free checkups',
            'event_date' => '2026-05-10', 'banner_file_id' => $banner->id, 'is_published' => true,
            'activity_category_id' => null,
            'photos' => [['file_id' => $photo->id, 'caption_en' => 'Queue', 'caption_ne' => null, 'sort_order' => 0]],
            'members' => [['name' => 'Dr. Guest', 'sort_order' => 0]],
        ], null);

        $this->assertSame('health-camp', $activity->slug);
        $this->assertCount(1, $activity->photos);
        $this->assertCount(1, $activity->members);
        $this->assertSame('Dr. Guest', $activity->members->first()->displayName());

        $images = ActivityMedia::images($activity->fresh(['banner', 'photos.file']));
        $this->assertCount(2, $images); // banner first, then 1 photo
        $this->assertSame($banner->id, $images[0]['file_id']);
    }

    public function test_save_requires_member_id_or_name_per_tag(): void
    {
        $this->assertSame(0, Activity::count()); // precondition

        try {
            app(ActivityService::class)->save([
                'title_en' => 'X', 'is_published' => false,
                'members' => [['sort_order' => 0]], // neither member_id nor name
            ], null);
            $this->fail('Expected InvalidArgumentException');
        } catch (\InvalidArgumentException $e) {
            // Pre-flight validation throws before any DB write, so nothing persists.
        }

        // Atomicity: no activity row, no orphan member row.
        $this->assertSame(0, Activity::count());
        $this->assertSame(0, ActivityMember::count());
    }
}
