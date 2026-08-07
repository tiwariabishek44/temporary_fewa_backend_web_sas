<?php

namespace Tests\Feature\SubOrgs;

use App\Models\AdBanner;
use App\Models\File;
use App\Models\SubOrg;
use App\Support\SubOrgs\SubOrgContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event as EventFacade;
use Stancl\Tenancy\Events\TenantCreated;
use Stancl\Tenancy\Events\TenantDeleted;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\Feature\Tenancy\CreatesTenant;
use Tests\TestCase;

/**
 * Task 19c (Sub-Orgs SP1 Phase B): the real `AdBanner` model, scoped via
 * BelongsToSubOrg + SharesContent (protected string $subOrgModule =
 * 'ad_banner'), applying Task 14's Event template verbatim to the third of
 * the three Phase B banner models.
 *
 * AdBanner has NO dedicated public read cache: AdBannerController queries
 * AdBanner::query()->activeAt()->forTargetPage(...)/forOverlay() directly,
 * with no TenantCache::remember() wrapper (grepped -- confirmed absent),
 * so there is no cache-bleed bug of the EventBoard/PressRoom/MediaGallery/
 * DownloadCenter class to fix here.
 *
 * `AdBannerDismissal`/`AdBannerEvent` (per-device dismissal + impression/
 * click/dismiss tracking rows) are analytics rows tied to a `User`/device,
 * not authored content -- they intentionally get NO own sub_org_id and
 * scope through `ad_banner_id`, same as EventAttachment/MediaItem. No test
 * coverage is added for them here beyond confirming (by the migration's
 * absence of any change to those two tables) that they were left untouched.
 */
class AdBannerSubOrgScopingTest extends TestCase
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
    private function freshAdBanners(): void
    {
        DB::table('sub_orgs')->delete();
        DB::table('sub_org_sharing_policies')->delete();
        AdBanner::withoutGlobalScopes()->delete();
    }

    public function test_no_op_when_no_current_suborg_returns_all_rows(): void
    {
        $tenant = $this->createTestTenant();
        $tenant->update(['max_suborgs' => 5]);
        $tenant->run(function () {
            $this->freshAdBanners();
            $uae = SubOrg::create(['slug' => 'uae', 'name_en' => 'UAE', 'status' => 'active']);
            $jpn = SubOrg::create(['slug' => 'jpn', 'name_en' => 'Japan', 'status' => 'active']);

            AdBanner::factory()->create(['sub_org_id' => null, 'title' => 'Master ad banner']);
            AdBanner::factory()->create(['sub_org_id' => $uae->id, 'title' => 'UAE ad banner']);
            AdBanner::factory()->create(['sub_org_id' => $jpn->id, 'title' => 'Japan ad banner']);

            SubOrgContext::clear();

            // Genuine no-op: with no active suborg the global scope adds no
            // constraint at all, so every row (regardless of owner) returns.
            $this->assertEqualsCanonicalizing(
                ['Master ad banner', 'UAE ad banner', 'Japan ad banner'],
                AdBanner::pluck('title')->all()
            );
        });
    }

    public function test_legacy_master_row_backfilled_by_column_default_is_visible_to_suborg_viewer(): void
    {
        $tenant = $this->createTestTenant();
        $tenant->update(['max_suborgs' => 5]);
        $tenant->run(function () {
            $this->freshAdBanners();
            $uae = SubOrg::create(['slug' => 'uae', 'name_en' => 'UAE', 'status' => 'active']);
            $jpn = SubOrg::create(['slug' => 'jpn', 'name_en' => 'Japan', 'status' => 'active']);

            $fileId = File::factory()->create()->id;

            // Simulate a pre-migration row exactly as it looks the instant
            // this task's additive migration runs: sub_org_id stays NULL,
            // share_scope auto-backfills to 'master_all' via the column
            // default. Insert via the query builder (omitting the three new
            // columns plus every other required NOT NULL column --
            // image_file_id, redirect_url, target_pages) so both the ALTER
            // TABLE default AND the absence of the model's creating() hook
            // are exercised the same way a real legacy row would be.
            DB::table('ad_banners')->insert([
                'title' => 'Legacy master ad banner',
                'image_file_id' => $fileId,
                'redirect_url' => 'https://example.com',
                'target_pages' => json_encode([AdBanner::PAGE_HOME]),
                'is_active' => true,
                'show_as_overlay' => false,
                'show_on_web' => true,
                'show_on_mobile' => true,
                'click_count' => 0,
                'impression_count' => 0,
                'dismiss_count' => 0,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $raw = DB::table('ad_banners')->where('title', 'Legacy master ad banner')->first();
            $this->assertNull($raw->sub_org_id);
            $this->assertSame('master_all', $raw->share_scope);

            // A Japan-owned row so this assertion is non-vacuous: without
            // BelongsToSubOrg actually scoping the model, this row would
            // also show up to the UAE viewer below, failing the assertion.
            AdBanner::factory()->create(['sub_org_id' => $jpn->id, 'title' => 'Japan ad banner']);

            SubOrgContext::set($uae->fresh());

            // A legacy master row (share_scope defaulted, never touched by
            // the model) must still be treated as broadcast -- existing
            // content must not vanish for suborg viewers just because this
            // migration shipped -- while Japan's sibling row stays hidden.
            $this->assertEqualsCanonicalizing(['Legacy master ad banner'], AdBanner::pluck('title')->all());
        });
    }

    public function test_suborg_viewer_sees_master_and_own_but_not_sibling_leak(): void
    {
        $tenant = $this->createTestTenant();
        $tenant->update(['max_suborgs' => 5]);
        $tenant->run(function () {
            $this->freshAdBanners();
            $uae = SubOrg::create(['slug' => 'uae', 'name_en' => 'UAE', 'status' => 'active']);
            $jpn = SubOrg::create(['slug' => 'jpn', 'name_en' => 'Japan', 'status' => 'active']);

            AdBanner::factory()->create(['sub_org_id' => null, 'title' => 'Master ad banner']);
            AdBanner::factory()->create(['sub_org_id' => $uae->id, 'title' => 'UAE ad banner']);
            AdBanner::factory()->create(['sub_org_id' => $jpn->id, 'title' => 'Japan ad banner']);

            SubOrgContext::set($uae->fresh());

            $titles = AdBanner::pluck('title')->all();

            $this->assertEqualsCanonicalizing(['Master ad banner', 'UAE ad banner'], $titles);
            // Leak guard: Japan's ad banner must never surface to the UAE
            // viewer (ad_banner's suborg_to_suborg default is 'deny' per
            // config/suborgs.php).
            $this->assertNotContains('Japan ad banner', $titles);
        });
    }

    /**
     * Proves the exact query AdBannerController::index() runs
     * (AdBanner::query()->activeAt()->forTargetPage($page)->where(show_on_mobile))
     * is gate-scoped end-to-end via the real Eloquent model -- no cache
     * layer is involved (mirrors ActivitySubOrgScopingTest's "no caching
     * layer involved" proof for the same reason).
     */
    public function test_ad_banner_controllers_index_query_is_gate_scoped_with_no_caching_layer_involved(): void
    {
        $tenant = $this->createTestTenant();
        $tenant->update(['max_suborgs' => 5]);
        $tenant->run(function () {
            $this->freshAdBanners();
            $uae = SubOrg::create(['slug' => 'uae', 'name_en' => 'UAE', 'status' => 'active']);
            $jpn = SubOrg::create(['slug' => 'jpn', 'name_en' => 'Japan', 'status' => 'active']);

            AdBanner::factory()->create(['sub_org_id' => null, 'title' => 'Master ad banner', 'target_pages' => [AdBanner::PAGE_HOME], 'show_on_mobile' => true]);
            AdBanner::factory()->create(['sub_org_id' => $uae->id, 'title' => 'UAE ad banner', 'target_pages' => [AdBanner::PAGE_HOME], 'show_on_mobile' => true]);
            AdBanner::factory()->create(['sub_org_id' => $jpn->id, 'title' => 'Japan ad banner', 'target_pages' => [AdBanner::PAGE_HOME], 'show_on_mobile' => true]);

            $query = fn () => AdBanner::query()
                ->activeAt()
                ->forTargetPage(AdBanner::PAGE_HOME)
                ->where('show_on_mobile', true)
                ->pluck('title')
                ->all();

            SubOrgContext::clear();
            $this->assertEqualsCanonicalizing(['Master ad banner', 'UAE ad banner', 'Japan ad banner'], $query());

            SubOrgContext::set($uae->fresh());
            $titles = $query();
            $this->assertEqualsCanonicalizing(['Master ad banner', 'UAE ad banner'], $titles);
            $this->assertNotContains('Japan ad banner', $titles);
        });
    }
}
