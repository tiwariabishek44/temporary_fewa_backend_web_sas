<?php

namespace Tests\Feature\Activities\Public;

use App\Models\Activity;
use App\Models\ActivityCategory;
use App\Models\ActivityMember;
use App\Models\AppSetting;
use App\Models\Member;
use App\Models\User;
use App\Support\Settings\Settings;
use Stancl\Tenancy\Middleware\InitializeTenancyByDomainOrSubdomain;
use Stancl\Tenancy\Middleware\PreventAccessFromCentralDomains;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * Public "Our Works" smoke tests.
 *
 * Covers:
 *  (a) Feed shows only published activities, not unpublished ones.
 *  (b) ?category=<slug> filter scopes the feed.
 *  (c) /our-works/{slug} detail renders title, caption, and a member display name.
 *  (d) Unpublished activity 404s on the detail page.
 *  (e) Module gate: routes 404 when activities module is disabled.
 *
 * NOTE: The vanilla-JS lightbox and mosaic interactions are NOT covered here —
 * they require a real browser session (Playwright / Chrome DevTools MCP).
 * Verified in a browser during Phase 3 integration.
 */
class PublicActivitiesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // The test host (localhost) is a central domain — skip tenancy middleware
        // to match the pattern used by LegalPublicAccessTest, TickerApiTest, etc.
        $this->withoutMiddleware([
            PreventAccessFromCentralDomains::class,
            InitializeTenancyByDomainOrSubdomain::class,
        ]);

        // Enable the activities module so routes pass CheckModuleEnabled
        $this->enableModule(true);
    }

    // -------------------------------------------------------------------------
    // Helpers
    // -------------------------------------------------------------------------

    private function enableModule(bool $enabled): void
    {
        AppSetting::query()->updateOrCreate(
            ['key' => 'modules.activities'],
            ['value_bool' => $enabled, 'value_string' => null, 'value_int' => null, 'value_json' => null]
        );
        Settings::flushCache();
    }

    // -------------------------------------------------------------------------
    // (a) Feed shows only published activities
    // -------------------------------------------------------------------------

    public function test_index_shows_only_published_activities(): void
    {
        $published = Activity::factory()->published()->create([
            'title_en' => 'Community Health Camp',
        ]);
        Activity::factory()->create([
            'title_en' => 'Unpublished Draft Event',
            'is_published' => false,
        ]);

        $response = $this->get('/our-works');

        $response->assertOk();
        $response->assertSee('Community Health Camp', false);
        $response->assertDontSee('Unpublished Draft Event', false);
    }

    // -------------------------------------------------------------------------
    // (b) ?category=<slug> filter
    // -------------------------------------------------------------------------

    public function test_index_filters_by_category_slug(): void
    {
        $catA = ActivityCategory::factory()->create(['name_en' => 'Health', 'slug' => 'health']);
        $catB = ActivityCategory::factory()->create(['name_en' => 'Education', 'slug' => 'education']);

        $healthActivity = Activity::factory()->published()->create([
            'title_en' => 'Blood Donation Drive',
            'activity_category_id' => $catA->id,
        ]);
        $eduActivity = Activity::factory()->published()->create([
            'title_en' => 'Scholarship Award',
            'activity_category_id' => $catB->id,
        ]);

        $response = $this->get('/our-works?category=health');

        $response->assertOk();
        $response->assertSee('Blood Donation Drive', false);
        $response->assertDontSee('Scholarship Award', false);
    }

    public function test_index_all_category_shows_all_published(): void
    {
        $catA = ActivityCategory::factory()->create(['slug' => 'sports']);
        $catB = ActivityCategory::factory()->create(['slug' => 'arts']);

        Activity::factory()->published()->create([
            'title_en' => 'Football Tournament',
            'activity_category_id' => $catA->id,
        ]);
        Activity::factory()->published()->create([
            'title_en' => 'Art Exhibition',
            'activity_category_id' => $catB->id,
        ]);

        $response = $this->get('/our-works');

        $response->assertOk();
        $response->assertSee('Football Tournament', false);
        $response->assertSee('Art Exhibition', false);
    }

    // -------------------------------------------------------------------------
    // (c) Detail page renders title, caption, and member display name
    // -------------------------------------------------------------------------

    public function test_show_renders_title_and_description(): void
    {
        $activity = Activity::factory()->published()->create([
            'title_en'       => 'Tree Planting Day',
            'description_en' => 'We planted 500 saplings across the district.',
            'slug'           => 'tree-planting-day',
        ]);

        $response = $this->get('/our-works/tree-planting-day');

        $response->assertOk();
        $response->assertSee('Tree Planting Day', false);
        $response->assertSee('We planted 500 saplings', false);
    }

    public function test_show_renders_member_display_name(): void
    {
        $user   = User::factory()->create(['name' => 'Sita Rai']);
        $member = Member::factory()->create(['user_id' => $user->id]);

        $activity = Activity::factory()->published()->create([
            'title_en' => 'Cleanup Campaign',
            'slug'     => 'cleanup-campaign',
        ]);
        ActivityMember::create([
            'activity_id' => $activity->id,
            'member_id'   => $member->id,
            'sort_order'  => 0,
        ]);

        $response = $this->get('/our-works/cleanup-campaign');

        $response->assertOk();
        $response->assertSee('Sita Rai', false);
    }

    public function test_show_renders_free_text_member_name(): void
    {
        $activity = Activity::factory()->published()->create([
            'title_en' => 'Relief Distribution',
            'slug'     => 'relief-distribution',
        ]);
        ActivityMember::create([
            'activity_id' => $activity->id,
            'name'        => 'Guest Volunteer',
            'sort_order'  => 0,
        ]);

        $response = $this->get('/our-works/relief-distribution');

        $response->assertOk();
        $response->assertSee('Guest Volunteer', false);
    }

    // -------------------------------------------------------------------------
    // (d) Unpublished activity is not accessible on detail page
    // -------------------------------------------------------------------------

    public function test_show_returns_404_for_unpublished_activity(): void
    {
        $activity = Activity::factory()->create([
            'title_en'     => 'Secret Draft',
            'slug'         => 'secret-draft',
            'is_published' => false,
        ]);

        $this->get('/our-works/secret-draft')->assertNotFound();
    }

    public function test_show_returns_404_for_nonexistent_slug(): void
    {
        $this->get('/our-works/does-not-exist')->assertNotFound();
    }

    // -------------------------------------------------------------------------
    // Active-category gate (spec §6): only activities in active categories show;
    // null-category published activities still appear.
    // -------------------------------------------------------------------------

    public function test_inactive_category_activity_is_hidden_and_null_category_still_shows(): void
    {
        $inactiveCat = ActivityCategory::factory()->create([
            'slug'      => 'archived',
            'is_active' => false,
        ]);

        // Published, but its category was deactivated → must NOT appear / must 404.
        $hidden = Activity::factory()->published()->create([
            'title_en'             => 'Deactivated Category Event',
            'slug'                 => 'deactivated-category-event',
            'activity_category_id' => $inactiveCat->id,
        ]);

        // Published with NO category → still appears.
        $visible = Activity::factory()->published()->create([
            'title_en'             => 'Uncategorized Public Event',
            'slug'                 => 'uncategorized-public-event',
            'activity_category_id' => null,
        ]);

        // Feed: hidden absent, null-category visible.
        $feed = $this->get('/our-works');
        $feed->assertOk();
        $feed->assertDontSee('Deactivated Category Event', false);
        $feed->assertSee('Uncategorized Public Event', false);

        // Detail: inactive-category activity 404s; null-category activity renders.
        $this->get('/our-works/deactivated-category-event')->assertNotFound();
        $this->get('/our-works/uncategorized-public-event')->assertOk();
    }

    // -------------------------------------------------------------------------
    // Lightbox: rendered HTML contains full gallery JSON for 5+ photo activities
    // -------------------------------------------------------------------------

    public function test_index_renders_full_gallery_json_when_activity_has_more_than_4_photos(): void
    {
        $activity = Activity::factory()->published()->create([
            'title_en' => 'Gallery Activity',
            'slug'     => 'gallery-activity',
        ]);

        // Create 5 photo records (only 4 shown in mosaic, but all 5 should be in JSON)
        $photoUrls = [];
        for ($i = 1; $i <= 5; $i++) {
            $file = \App\Models\File::create([
                'disk'          => 'public',
                'path'          => "uploads/activity_photo/photo-{$i}.jpg",
                'original_name' => "photo-{$i}.jpg",
                'mime_type'     => 'image/jpeg',
                'size'          => 1024,
                'scope'         => 'public',
                'collection'    => 'activity_photo',
            ]);
            $photoUrls[] = $file->path;
            \App\Models\ActivityPhoto::create([
                'activity_id' => $activity->id,
                'file_id'     => $file->id,
                'caption_en'  => "Caption {$i}",
                'sort_order'  => $i - 1,
            ]);
        }

        $response = $this->get('/our-works');
        $response->assertOk();

        // The page must contain the JSON gallery data block for the activity
        $html = $response->getContent();
        $this->assertStringContainsString('data-activity-gallery="act-' . $activity->id . '"', $html);

        // The JSON must contain all 5 image URLs (not just the 4 visible tiles)
        $pattern = '/data-activity-gallery="act-' . $activity->id . '">[\s]*(\[.*?\])[\s]*<\/script>/s';
        if (preg_match($pattern, $html, $matches)) {
            $gallery = json_decode(trim($matches[1]), true);
            $this->assertNotNull($gallery, 'Gallery JSON must be valid JSON (got: ' . substr($matches[1], 0, 200) . ')');
            $this->assertCount(5, $gallery, 'JSON gallery must contain all 5 images, not just the 4 visible tiles');
        } else {
            $this->fail('Gallery JSON script block not found in rendered HTML for activity ' . $activity->id);
        }
    }

    // -------------------------------------------------------------------------
    // (e) Module gate
    // -------------------------------------------------------------------------

    public function test_routes_return_404_when_module_disabled(): void
    {
        $this->enableModule(false);

        $this->get('/our-works')->assertNotFound();
        $this->get('/our-works/any-slug')->assertNotFound();
    }
}
