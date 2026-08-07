<?php

namespace Tests\Feature\SubOrgs;

use App\Models\Banner;
use App\Models\BannerSlot;
use App\Models\BannerSlotAssignment;
use App\Models\SubOrg;
use App\Support\Content\BannerFeedService;
use App\Support\SubOrgs\SubOrgContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event as EventFacade;
use Stancl\Tenancy\Events\TenantCreated;
use Stancl\Tenancy\Events\TenantDeleted;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\Feature\Tenancy\CreatesTenant;
use Tests\TestCase;

/**
 * Task 19a (Sub-Orgs SP1 Phase B): the real `Banner` model (admin screen
 * "App Slider", config/module key `app_slider` -- see Banner.php's
 * docblock for the naming trap this key resolves), scoped via
 * BelongsToSubOrg + SharesContent applying Task 14's Event template
 * verbatim.
 *
 * Banner has NO dedicated public read cache: BannerFeedService (used by
 * both /api/v1/banners and /api/v1/app-slider) queries directly via
 * $slot->assignments()->whereHas('banner', ...) / $assignment->banner with
 * no TenantCache::remember() wrapper (grepped -- confirmed absent), so
 * there is no cache-bleed bug of the EventBoard/PressRoom/MediaGallery/
 * DownloadCenter class to fix here. The wrinkle specific to Banner is
 * structural instead: the public read path never queries Banner::query()
 * directly, it reaches Banner rows only through BannerSlotAssignment's
 * `banner` BelongsTo relation and a whereHas('banner', ...) subquery --
 * this test proves the BelongsToSubOrg global scope still applies through
 * that indirection (Eloquent relation queries use the related model's own
 * query builder, so global scopes attach automatically, but this is worth
 * asserting explicitly since it's the "BannerSlot-based" wrinkle the Phase
 * B plan flagged for this task).
 */
class BannerSubOrgScopingTest extends TestCase
{
    use CreatesTenant, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        EventFacade::fake([TenantCreated::class, TenantDeleted::class]);
    }

    protected function tearDown(): void
    {
        SubOrgContext::clear();
        parent::tearDown();
    }

    /** See NewsSubOrgScopingTest::freshNews() for why this is needed. */
    private function freshBanners(): void
    {
        DB::table('sub_orgs')->delete();
        DB::table('sub_org_sharing_policies')->delete();
        Banner::withoutGlobalScopes()->delete();
    }

    public function test_no_op_when_no_current_suborg_returns_all_rows(): void
    {
        $tenant = $this->createTestTenant();
        $tenant->update(['max_suborgs' => 5]);
        $tenant->run(function () {
            $this->freshBanners();
            $uae = SubOrg::create(['slug' => 'uae', 'name_en' => 'UAE', 'status' => 'active']);
            $jpn = SubOrg::create(['slug' => 'jpn', 'name_en' => 'Japan', 'status' => 'active']);

            Banner::factory()->create(['sub_org_id' => null, 'title_en' => 'Master banner']);
            Banner::factory()->create(['sub_org_id' => $uae->id, 'title_en' => 'UAE banner']);
            Banner::factory()->create(['sub_org_id' => $jpn->id, 'title_en' => 'Japan banner']);

            SubOrgContext::clear();

            // Genuine no-op: with no active suborg the global scope adds no
            // constraint at all, so every row (regardless of owner) returns.
            $this->assertEqualsCanonicalizing(
                ['Master banner', 'UAE banner', 'Japan banner'],
                Banner::pluck('title_en')->all()
            );
        });
    }

    public function test_legacy_master_row_backfilled_by_column_default_is_visible_to_suborg_viewer(): void
    {
        $tenant = $this->createTestTenant();
        $tenant->update(['max_suborgs' => 5]);
        $tenant->run(function () {
            $this->freshBanners();
            $uae = SubOrg::create(['slug' => 'uae', 'name_en' => 'UAE', 'status' => 'active']);
            $jpn = SubOrg::create(['slug' => 'jpn', 'name_en' => 'Japan', 'status' => 'active']);

            // Simulate a pre-migration row exactly as it looks the instant
            // this task's additive migration runs: sub_org_id stays NULL,
            // share_scope auto-backfills to 'master_all' via the column
            // default. Insert via the query builder (omitting the three new
            // columns) so both the ALTER TABLE default AND the absence of
            // the model's creating() hook are exercised the same way a real
            // legacy row would be.
            // Hybrid JSON i18n: `title_en` is now a STORED generated column
            // (read-only). Write the canonical `title` JSON base so this raw
            // legacy-row insert exercises the ALTER TABLE defaults without
            // hitting the read-only generated column.
            DB::table('banners')->insert([
                'title' => json_encode(['en' => 'Legacy master banner']),
                'publish_status' => 'draft',
                'click_count' => 0,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $raw = DB::table('banners')->where('title_en', 'Legacy master banner')->first();
            $this->assertNull($raw->sub_org_id);
            $this->assertSame('master_all', $raw->share_scope);

            // A Japan-owned row so this assertion is non-vacuous: without
            // BelongsToSubOrg actually scoping the model, this row would
            // also show up to the UAE viewer below, failing the assertion.
            Banner::factory()->create(['sub_org_id' => $jpn->id, 'title_en' => 'Japan banner']);

            SubOrgContext::set($uae->fresh());

            // A legacy master row (share_scope defaulted, never touched by
            // the model) must still be treated as broadcast -- existing
            // content must not vanish for suborg viewers just because this
            // migration shipped -- while Japan's sibling row stays hidden.
            $this->assertEqualsCanonicalizing(['Legacy master banner'], Banner::pluck('title_en')->all());
        });
    }

    public function test_suborg_viewer_sees_master_and_own_but_not_sibling_leak(): void
    {
        $tenant = $this->createTestTenant();
        $tenant->update(['max_suborgs' => 5]);
        $tenant->run(function () {
            $this->freshBanners();
            $uae = SubOrg::create(['slug' => 'uae', 'name_en' => 'UAE', 'status' => 'active']);
            $jpn = SubOrg::create(['slug' => 'jpn', 'name_en' => 'Japan', 'status' => 'active']);

            Banner::factory()->create(['sub_org_id' => null, 'title_en' => 'Master banner']);
            Banner::factory()->create(['sub_org_id' => $uae->id, 'title_en' => 'UAE banner']);
            Banner::factory()->create(['sub_org_id' => $jpn->id, 'title_en' => 'Japan banner']);

            SubOrgContext::set($uae->fresh());

            $titles = Banner::pluck('title_en')->all();

            $this->assertEqualsCanonicalizing(['Master banner', 'UAE banner'], $titles);
            // Leak guard: Japan's banner must never surface to the UAE viewer
            // (app_slider's suborg_to_suborg default is 'deny' per config/suborgs.php).
            $this->assertNotContains('Japan banner', $titles);
        });
    }

    /**
     * The structural wrinkle for this task: prove the real public read path
     * (BannerFeedService::publishedBannersForSlot(), used by both
     * /api/v1/banners and /api/v1/app-slider) is scoped correctly even
     * though it never calls Banner::query() directly -- it reaches Banner
     * rows only through BannerSlot->assignments()->whereHas('banner', ...)
     * and $assignment->banner. If BelongsToSubOrg's global scope did NOT
     * propagate through that relation indirection, this test would fail by
     * leaking Japan's banner to the UAE viewer.
     */
    public function test_banner_feed_service_through_slot_assignments_respects_suborg_scope(): void
    {
        $tenant = $this->createTestTenant();
        $tenant->update(['max_suborgs' => 5]);
        $tenant->run(function () {
            $this->freshBanners();
            DB::table('banner_slot_assignments')->delete();
            BannerSlot::query()->delete();

            $uae = SubOrg::create(['slug' => 'uae', 'name_en' => 'UAE', 'status' => 'active']);
            $jpn = SubOrg::create(['slug' => 'jpn', 'name_en' => 'Japan', 'status' => 'active']);

            $slot = BannerSlot::query()->create([
                'code' => 'app_home_top',
                'name_en' => 'App Home Top',
                'max_items' => 5,
                'is_active' => true,
            ]);

            $master = Banner::factory()->published()->create(['sub_org_id' => null, 'title_en' => 'Master banner']);
            $uaeBanner = Banner::factory()->published()->create(['sub_org_id' => $uae->id, 'title_en' => 'UAE banner']);
            $jpnBanner = Banner::factory()->published()->create(['sub_org_id' => $jpn->id, 'title_en' => 'Japan banner']);

            foreach ([$master, $uaeBanner, $jpnBanner] as $banner) {
                BannerSlotAssignment::query()->create([
                    'banner_id' => $banner->id,
                    'banner_slot_id' => $slot->id,
                    'weight' => 100,
                    'order_index' => 100,
                    'is_active' => true,
                ]);
            }

            SubOrgContext::clear();
            $masterTitles = (new BannerFeedService)->publishedBannersForSlot('app_home_top')['banners']->pluck('title_en')->all();
            $this->assertEqualsCanonicalizing(['Master banner', 'UAE banner', 'Japan banner'], $masterTitles);

            SubOrgContext::set($uae->fresh());
            $uaeTitles = (new BannerFeedService)->publishedBannersForSlot('app_home_top')['banners']->pluck('title_en')->all();

            $this->assertEqualsCanonicalizing(['Master banner', 'UAE banner'], $uaeTitles);
            $this->assertNotContains('Japan banner', $uaeTitles);
        });
    }
}
