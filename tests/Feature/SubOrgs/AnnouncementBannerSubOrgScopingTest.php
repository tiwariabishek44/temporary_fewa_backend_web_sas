<?php

namespace Tests\Feature\SubOrgs;

use App\Models\AnnouncementBanner;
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
 * Task 19b (Sub-Orgs SP1 Phase B): the real `AnnouncementBanner` model,
 * scoped via BelongsToSubOrg + SharesContent (protected string
 * $subOrgModule = 'announcement_banner'), applying Task 14's Event
 * template verbatim to the second of the three Phase B banner models.
 *
 * AnnouncementBanner has NO dedicated public read cache: the
 * `AnnouncementController` (/api/v1/announcements) queries
 * AnnouncementBanner::query()->live()->get() directly, with no
 * TenantCache::remember() wrapper (grepped -- confirmed absent), so there
 * is no cache-bleed bug of the EventBoard/PressRoom/MediaGallery/
 * DownloadCenter class to fix here. NOTE: the route carries a
 * `cache.public` middleware (App\Http\Middleware\PublicCacheControl) that
 * annotates the response with a `Cache-Control: public` header for
 * CDN/browser caching -- it does not add server-side data caching (no
 * Vary header either), so it is not a suborg cache-bleed vector in this
 * codebase (no CDN sits in front today per the VPS deploy topology), but is
 * flagged in this task's handoff notes as worth a look during Task 20's API
 * verification pass.
 */
class AnnouncementBannerSubOrgScopingTest extends TestCase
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
    private function freshAnnouncementBanners(): void
    {
        DB::table('sub_orgs')->delete();
        DB::table('sub_org_sharing_policies')->delete();
        AnnouncementBanner::withoutGlobalScopes()->delete();
    }

    public function test_no_op_when_no_current_suborg_returns_all_rows(): void
    {
        $tenant = $this->createTestTenant();
        $tenant->update(['max_suborgs' => 5]);
        $tenant->run(function () {
            $this->freshAnnouncementBanners();
            $uae = SubOrg::create(['slug' => 'uae', 'name_en' => 'UAE', 'status' => 'active']);
            $jpn = SubOrg::create(['slug' => 'jpn', 'name_en' => 'Japan', 'status' => 'active']);

            AnnouncementBanner::factory()->create(['sub_org_id' => null, 'title' => 'Master announcement']);
            AnnouncementBanner::factory()->create(['sub_org_id' => $uae->id, 'title' => 'UAE announcement']);
            AnnouncementBanner::factory()->create(['sub_org_id' => $jpn->id, 'title' => 'Japan announcement']);

            SubOrgContext::clear();

            // Genuine no-op: with no active suborg the global scope adds no
            // constraint at all, so every row (regardless of owner) returns.
            $this->assertEqualsCanonicalizing(
                ['Master announcement', 'UAE announcement', 'Japan announcement'],
                AnnouncementBanner::pluck('title')->all()
            );
        });
    }

    public function test_legacy_master_row_backfilled_by_column_default_is_visible_to_suborg_viewer(): void
    {
        $tenant = $this->createTestTenant();
        $tenant->update(['max_suborgs' => 5]);
        $tenant->run(function () {
            $this->freshAnnouncementBanners();
            $uae = SubOrg::create(['slug' => 'uae', 'name_en' => 'UAE', 'status' => 'active']);
            $jpn = SubOrg::create(['slug' => 'jpn', 'name_en' => 'Japan', 'status' => 'active']);

            // Simulate a pre-migration row exactly as it looks the instant
            // this task's additive migration runs: sub_org_id stays NULL,
            // share_scope auto-backfills to 'master_all' via the column
            // default. Insert via the query builder (omitting the three new
            // columns plus the required NOT NULL 'title') so both the ALTER
            // TABLE default AND the absence of the model's creating() hook
            // are exercised the same way a real legacy row would be.
            DB::table('announcement_banners')->insert([
                'title' => 'Legacy master announcement',
                'is_active' => true,
                'display_order' => 0,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $raw = DB::table('announcement_banners')->where('title', 'Legacy master announcement')->first();
            $this->assertNull($raw->sub_org_id);
            $this->assertSame('master_all', $raw->share_scope);

            // A Japan-owned row so this assertion is non-vacuous: without
            // BelongsToSubOrg actually scoping the model, this row would
            // also show up to the UAE viewer below, failing the assertion.
            AnnouncementBanner::factory()->create(['sub_org_id' => $jpn->id, 'title' => 'Japan announcement']);

            SubOrgContext::set($uae->fresh());

            // A legacy master row (share_scope defaulted, never touched by
            // the model) must still be treated as broadcast -- existing
            // content must not vanish for suborg viewers just because this
            // migration shipped -- while Japan's sibling row stays hidden.
            $this->assertEqualsCanonicalizing(['Legacy master announcement'], AnnouncementBanner::pluck('title')->all());
        });
    }

    public function test_suborg_viewer_sees_master_and_own_but_not_sibling_leak(): void
    {
        $tenant = $this->createTestTenant();
        $tenant->update(['max_suborgs' => 5]);
        $tenant->run(function () {
            $this->freshAnnouncementBanners();
            $uae = SubOrg::create(['slug' => 'uae', 'name_en' => 'UAE', 'status' => 'active']);
            $jpn = SubOrg::create(['slug' => 'jpn', 'name_en' => 'Japan', 'status' => 'active']);

            AnnouncementBanner::factory()->create(['sub_org_id' => null, 'title' => 'Master announcement']);
            AnnouncementBanner::factory()->create(['sub_org_id' => $uae->id, 'title' => 'UAE announcement']);
            AnnouncementBanner::factory()->create(['sub_org_id' => $jpn->id, 'title' => 'Japan announcement']);

            SubOrgContext::set($uae->fresh());

            $titles = AnnouncementBanner::pluck('title')->all();

            $this->assertEqualsCanonicalizing(['Master announcement', 'UAE announcement'], $titles);
            // Leak guard: Japan's announcement must never surface to the UAE
            // viewer (announcement_banner's suborg_to_suborg default is
            // 'deny' per config/suborgs.php).
            $this->assertNotContains('Japan announcement', $titles);
        });
    }

    /**
     * Proves the exact query AnnouncementController runs
     * (AnnouncementBanner::query()->live()->orderBy('display_order')->get())
     * is gate-scoped end-to-end via the real Eloquent model -- there is no
     * cache layer in the way that could serve a stale, wrong-scope result
     * (mirrors ActivitySubOrgScopingTest's "no caching layer involved"
     * proof for the same reason: this controller queries the model
     * directly, so the model-level scoping tests above already cover the
     * public read path; this test just also exercises the `live()` scope
     * used by that controller specifically).
     */
    public function test_announcement_controllers_live_query_is_gate_scoped_with_no_caching_layer_involved(): void
    {
        $tenant = $this->createTestTenant();
        $tenant->update(['max_suborgs' => 5]);
        $tenant->run(function () {
            $this->freshAnnouncementBanners();
            $uae = SubOrg::create(['slug' => 'uae', 'name_en' => 'UAE', 'status' => 'active']);
            $jpn = SubOrg::create(['slug' => 'jpn', 'name_en' => 'Japan', 'status' => 'active']);

            AnnouncementBanner::factory()->live()->create(['sub_org_id' => null, 'title' => 'Master announcement']);
            AnnouncementBanner::factory()->live()->create(['sub_org_id' => $uae->id, 'title' => 'UAE announcement']);
            AnnouncementBanner::factory()->live()->create(['sub_org_id' => $jpn->id, 'title' => 'Japan announcement']);

            SubOrgContext::clear();
            $this->assertEqualsCanonicalizing(
                ['Master announcement', 'UAE announcement', 'Japan announcement'],
                AnnouncementBanner::query()->live()->pluck('title')->all()
            );

            SubOrgContext::set($uae->fresh());
            $titles = AnnouncementBanner::query()->live()->pluck('title')->all();
            $this->assertEqualsCanonicalizing(['Master announcement', 'UAE announcement'], $titles);
            $this->assertNotContains('Japan announcement', $titles);
        });
    }
}
