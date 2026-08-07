<?php

namespace Tests\Feature\Activities\Api;

use App\Http\Controllers\Api\V1\Activities\ActivityCategoryController;
use App\Http\Controllers\Api\V1\Activities\ActivityController;
use App\Http\Resources\ActivityResource;
use App\Models\Activity;
use App\Models\ActivityCategory;
use App\Models\ActivityMember;
use App\Models\ActivityPhoto;
use App\Models\File;
use App\Models\Member;
use App\Models\User;
use Illuminate\Http\Request;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * Tests for ActivityResource, ActivityCategoryResource, and the
 * controller query/filter logic.
 *
 * Note: tenant API routes return 404 in test without full tenant context (known
 * limitation documented in reference_tenant_api_tests_404_locally.md).
 * We test at the Resource + controller level instead.
 */
class ActivityApiResourceTest extends TestCase
{
    use RefreshDatabase;

    // -----------------------------------------------------------------------
    // Helpers
    // -----------------------------------------------------------------------

    private function makeFile(string $collection = 'activity_banner'): File
    {
        return File::create([
            'disk'          => 'public',
            'path'          => "uploads/{$collection}/test.jpg",
            'original_name' => 'test.jpg',
            'mime_type'     => 'image/jpeg',
            'size'          => 1024,
            'scope'         => 'public',
            'collection'    => $collection,
        ]);
    }

    private function buildFullActivity(): Activity
    {
        $cat = ActivityCategory::factory()->create([
            'name_en'  => 'Community Events',
            'name_ne'  => 'सामुदायिक कार्यक्रम',
            'slug'     => 'community-events',
            'is_active' => true,
        ]);

        $banner = $this->makeFile('activity_banner');
        $photoFile = $this->makeFile('activity_photo');

        $activity = Activity::factory()->published()->create([
            'activity_category_id' => $cat->id,
            'title_en'             => 'Blood Donation Drive',
            'title_ne'             => 'रक्तदान अभियान',
            'description_en'       => 'Annual blood donation camp.',
            'description_ne'       => 'वार्षिक रक्तदान शिविर।',
            'slug'                 => 'blood-donation-drive',
            'event_date'           => '2026-07-15',
            'banner_file_id'       => $banner->id,
        ]);

        ActivityPhoto::create([
            'activity_id' => $activity->id,
            'file_id'     => $photoFile->id,
            'caption_en'  => 'Donors in line',
            'caption_ne'  => 'रक्तदाताहरू',
            'sort_order'  => 0,
        ]);

        // Linked member tag (resolves via user->name)
        $user = User::factory()->create(['name' => 'Dr. Ramesh KC']);
        $member = Member::factory()->create(['user_id' => $user->id]);
        ActivityMember::create([
            'activity_id' => $activity->id,
            'member_id'   => $member->id,
            'sort_order'  => 0,
        ]);

        // Free-text tag
        ActivityMember::create([
            'activity_id' => $activity->id,
            'name'        => 'Guest Volunteer',
            'sort_order'  => 1,
        ]);

        return $activity;
    }

    // -----------------------------------------------------------------------
    // ActivityResource shape — English locale
    // -----------------------------------------------------------------------

    public function test_activity_resource_shape_en(): void
    {
        $activity = $this->buildFullActivity();
        $loaded = $activity->load('banner', 'photos.file', 'members.member.user', 'category');

        $request = Request::create('/api/v1/activities/blood-donation-drive?lang=en');

        $result = ActivityResource::make($loaded)->resolve($request);

        // Core fields
        $this->assertSame($activity->id, $result['id']);
        $this->assertSame('blood-donation-drive', $result['slug']);
        $this->assertSame('Blood Donation Drive', $result['title']);
        $this->assertSame('Blood Donation Drive', $result['title_en']);
        $this->assertSame('रक्तदान अभियान', $result['title_ne']);
        $this->assertSame('Annual blood donation camp.', $result['description']);
        // event_date is ISO string
        $this->assertStringContainsString('2026-07-15', $result['event_date']);

        // Category nested
        $this->assertIsArray($result['category']);
        $this->assertSame('community-events', $result['category']['slug']);
        $this->assertSame('Community Events', $result['category']['name']);

        // images: banner first, then photo
        $this->assertIsArray($result['images']);
        $this->assertCount(2, $result['images']);
        $this->assertArrayHasKey('file_id', $result['images'][0]);
        $this->assertArrayHasKey('url', $result['images'][0]);
        $this->assertNull($result['images'][0]['caption']); // banner has no caption
        $this->assertSame('Donors in line', $result['images'][1]['caption']); // EN caption

        // tags
        $this->assertIsArray($result['tags']);
        $this->assertCount(2, $result['tags']);
        $this->assertSame('Dr. Ramesh KC', $result['tags'][0]['name']);
        $this->assertSame('Guest Volunteer', $result['tags'][1]['name']);
    }

    // -----------------------------------------------------------------------
    // ActivityResource shape — Nepali locale
    // -----------------------------------------------------------------------

    public function test_activity_resource_shape_ne(): void
    {
        $activity = $this->buildFullActivity();
        $loaded = $activity->load('banner', 'photos.file', 'members.member.user', 'category');

        $request = Request::create('/api/v1/activities/blood-donation-drive?lang=ne');

        $result = ActivityResource::make($loaded)->resolve($request);

        $this->assertSame('रक्तदान अभियान', $result['title']);
        $this->assertSame('वार्षिक रक्तदान शिविर।', $result['description']);

        // Category name falls back to NE
        $this->assertSame('सामुदायिक कार्यक्रम', $result['category']['name']);

        // Photo caption in NE
        $this->assertSame('रक्तदाताहरू', $result['images'][1]['caption']);
    }

    // -----------------------------------------------------------------------
    // Published-only scope
    // -----------------------------------------------------------------------

    public function test_index_excludes_unpublished_activities(): void
    {
        Activity::factory()->create(['is_published' => false, 'slug' => 'draft-act']);
        Activity::factory()->published()->create(['slug' => 'live-act']);

        $results = Activity::published()->ordered()
            ->with(['banner', 'photos.file', 'members.member.user', 'category'])
            ->get();

        $this->assertCount(1, $results);
        $this->assertSame('live-act', $results->first()->slug);
    }

    // -----------------------------------------------------------------------
    // Category slug filter
    // -----------------------------------------------------------------------

    public function test_index_category_slug_filter(): void
    {
        $cat1 = ActivityCategory::factory()->create(['slug' => 'health', 'is_active' => true]);
        $cat2 = ActivityCategory::factory()->create(['slug' => 'education', 'is_active' => true]);

        Activity::factory()->published()->create(['activity_category_id' => $cat1->id, 'slug' => 'health-act']);
        Activity::factory()->published()->create(['activity_category_id' => $cat2->id, 'slug' => 'edu-act']);

        $filtered = Activity::published()->ordered()
            ->whereHas('category', fn ($q) => $q->where('slug', 'health'))
            ->get();

        $this->assertCount(1, $filtered);
        $this->assertSame('health-act', $filtered->first()->slug);
    }

    // -----------------------------------------------------------------------
    // Controller index returns correct cursor envelope shape
    // -----------------------------------------------------------------------

    public function test_index_controller_returns_cursor_envelope(): void
    {
        Activity::factory()->published()->count(3)->create();

        $request = Request::create('/api/v1/activities?lang=en');
        $controller = new ActivityController;
        $response = $controller->index($request);

        $data = json_decode($response->getContent(), true);

        $this->assertNull($data['error']);
        $this->assertArrayHasKey('items', $data['data']);
        $this->assertIsArray($data['data']['items']);
        $this->assertArrayHasKey('cursors', $data['meta']);
        $this->assertArrayHasKey('next', $data['meta']['cursors']);
        $this->assertArrayHasKey('prev', $data['meta']['cursors']);
    }

    // -----------------------------------------------------------------------
    // Controller show returns model-not-found for unpublished (HTTP layer
    // converts this to a 404 response; testing via direct controller call
    // catches the Eloquent exception before the kernel can convert it).
    // -----------------------------------------------------------------------

    public function test_show_controller_404_for_unpublished(): void
    {
        Activity::factory()->create(['is_published' => false, 'slug' => 'secret']);

        $request = Request::create('/api/v1/activities/secret?lang=en');
        $controller = new ActivityController;

        $this->expectException(\Illuminate\Database\Eloquent\ModelNotFoundException::class);
        $controller->show($request, 'secret');
    }

    // -----------------------------------------------------------------------
    // ActivityCategoryController index
    // -----------------------------------------------------------------------

    public function test_category_index_returns_active_categories_only(): void
    {
        ActivityCategory::factory()->create(['name_en' => 'Active Cat', 'slug' => 'active-cat', 'is_active' => true]);
        ActivityCategory::factory()->create(['name_en' => 'Inactive Cat', 'slug' => 'inactive-cat', 'is_active' => false]);

        $request = Request::create('/api/v1/activity-categories?lang=en');
        $controller = new ActivityCategoryController;
        $response = $controller->index($request);

        $data = json_decode($response->getContent(), true);

        $this->assertNull($data['error']);
        $this->assertArrayHasKey('items', $data['data']);
        $this->assertCount(1, $data['data']['items']);
        $this->assertSame('active-cat', $data['data']['items'][0]['slug']);
    }

    // -----------------------------------------------------------------------
    // Category resource: lang switches name
    // -----------------------------------------------------------------------

    public function test_category_resource_localized_name_ne(): void
    {
        $cat = ActivityCategory::factory()->create([
            'name_en' => 'Health',
            'name_ne' => 'स्वास्थ्य',
            'slug'    => 'health',
        ]);

        $requestNe = Request::create('/?lang=ne');
        $ctrl = new ActivityCategoryController;
        $response = $ctrl->index($requestNe);
        $data = json_decode($response->getContent(), true);

        $this->assertSame('स्वास्थ्य', $data['data']['items'][0]['name']);
    }

    // -----------------------------------------------------------------------
    // API active-category gate
    // -----------------------------------------------------------------------

    public function test_index_excludes_activities_with_inactive_category(): void
    {
        $inactiveCat = ActivityCategory::factory()->create([
            'slug'      => 'archived',
            'is_active' => false,
        ]);
        $activeCat = ActivityCategory::factory()->create([
            'slug'      => 'active-cat',
            'is_active' => true,
        ]);

        // Activity with inactive category — should be excluded
        Activity::factory()->published()->create([
            'activity_category_id' => $inactiveCat->id,
            'slug'                 => 'hidden-act',
        ]);

        // Activity with active category — should appear
        Activity::factory()->published()->create([
            'activity_category_id' => $activeCat->id,
            'slug'                 => 'visible-act',
        ]);

        // Activity with null category — should appear
        Activity::factory()->published()->create([
            'activity_category_id' => null,
            'slug'                 => 'null-cat-act',
        ]);

        $request = Request::create('/api/v1/activities?lang=en');
        $controller = new ActivityController;
        $response = $controller->index($request);
        $data = json_decode($response->getContent(), true);

        $slugs = array_column($data['data']['items'], 'slug');
        $this->assertNotContains('hidden-act', $slugs, 'Activity with inactive category must be excluded from index');
        $this->assertContains('visible-act', $slugs, 'Activity with active category must appear in index');
        $this->assertContains('null-cat-act', $slugs, 'Activity with null category must appear in index');
    }

    public function test_show_returns_404_for_activity_with_inactive_category(): void
    {
        $inactiveCat = ActivityCategory::factory()->create([
            'slug'      => 'archived-2',
            'is_active' => false,
        ]);

        Activity::factory()->published()->create([
            'activity_category_id' => $inactiveCat->id,
            'slug'                 => 'inactive-cat-show',
        ]);

        $request = Request::create('/api/v1/activities/inactive-cat-show?lang=en');
        $controller = new ActivityController;

        $this->expectException(\Illuminate\Database\Eloquent\ModelNotFoundException::class);
        $controller->show($request, 'inactive-cat-show');
    }

    public function test_show_returns_activity_with_null_category(): void
    {
        $activity = Activity::factory()->published()->create([
            'activity_category_id' => null,
            'slug'                 => 'null-cat-show',
        ]);

        $request = Request::create('/api/v1/activities/null-cat-show?lang=en');
        $controller = new ActivityController;
        $response = $controller->show($request, 'null-cat-show');

        $data = json_decode($response->getContent(), true);
        $this->assertNull($data['error']);
        $this->assertSame('null-cat-show', $data['data']['slug']);
    }

    // -----------------------------------------------------------------------
    // ActivityResource: no category (null category_id)
    // -----------------------------------------------------------------------

    public function test_activity_resource_without_category(): void
    {
        $activity = Activity::factory()->published()->create([
            'activity_category_id' => null,
            'slug'                 => 'no-cat-act',
        ]);

        $loaded = $activity->load('banner', 'photos.file', 'members.member.user', 'category');
        $request = Request::create('/api/v1/activities/no-cat-act?lang=en');
        $result = ActivityResource::make($loaded)->resolve($request);

        $this->assertNull($result['category']);
        $this->assertIsArray($result['images']);
        $this->assertIsArray($result['tags']);
    }
}
