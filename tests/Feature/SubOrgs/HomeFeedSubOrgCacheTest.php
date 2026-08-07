<?php

namespace Tests\Feature\SubOrgs;

use App\Models\AppSetting;
use App\Models\Download;
use App\Models\Event as EventModel;
use App\Models\News;
use App\Models\PressRelease;
use App\Models\SubOrg;
use App\Models\User;
use App\Services\Mobile\HomeFeedService;
use App\Support\Cache\TenantCache;
use App\Support\Settings\Settings;
use App\Support\SubOrgs\SubOrgContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use ReflectionMethod;
use Stancl\Tenancy\Events\TenantCreated;
use Stancl\Tenancy\Events\TenantDeleted;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\Feature\Tenancy\CreatesTenant;
use Tests\TestCase;

/**
 * Task 9 (Sub-Orgs SP1 Phase A), closing a gap flagged in the Task 8 review:
 * `HomeFeedService`'s outer cache key (buildSharedBody(), ~line 88-99) and
 * `versionHash()` (~line 368-403, backed by raw DB::table('news')->max(...)
 * etc.) were NOT dimensioned by the active suborg, even though the
 * underlying Newsroom/NoticeBoard reads it composes are already suborg-
 * scoped (Tasks 6-8's global scope + Task 8's cache-key fix). Without this
 * fix a suborg could be served the master's (or a sibling's) cached home
 * feed for up to CACHE_TTL_SECONDS. Mirrors PublicContentScopingTest's
 * frozen-clock collision setup so the "version" part of the key is
 * guaranteed identical across contexts, isolating the suborg-dimension fix
 * as the only thing that can prevent a leak.
 *
 * Task 21 (Sub-Orgs SP1 Phase B) extends this file: `versionHash()`'s
 * `$parts` array only listed `events`/`press_releases`/`board_members` from
 * the Phase B model set -- `activities`, `media_albums`, `downloads`,
 * `banners`, `announcement_banners`, and `ad_banners` were missing, so an
 * admin edit to e.g. a Download would not bust the outer cache until the
 * next natural TTL expiry (up to CACHE_TTL_SECONDS staleness -- NOT a
 * suborg leak, since the per-request Eloquent scope on each model still
 * gates correctly regardless of this hash; see `test_version_hash_changes_
 * when_a_download_row_is_added` below). Separately,
 * `test_build_scopes_events_and_press_releases_for_a_suborg_viewer` proves
 * the two Phase B models that DO flow into the home feed (Event,
 * PressRelease -- already in `$parts` before this task) are suborg-scoped
 * end-to-end through `HomeFeedService::build()`, mirroring the pre-existing
 * News-based test above. `SduiComposer` was read in full and confirmed to
 * compose only from `$homeFeed`'s already-scoped arrays (news/notices/
 * events) with no direct model queries of its own -- it needed zero code
 * change and has no test here since it surfaces nothing new to scope.
 */
class HomeFeedSubOrgCacheTest extends TestCase
{
    use CreatesTenant, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Event::fake([TenantCreated::class, TenantDeleted::class]);
    }

    protected function tearDown(): void
    {
        SubOrgContext::clear();
        parent::tearDown();
    }

    private function freshContent(): void
    {
        DB::table('sub_orgs')->delete();
        DB::table('sub_org_sharing_policies')->delete();
        News::withoutGlobalScopes()->delete();
        // Task 21 (Phase B): also clear the Phase B tables the new tests
        // below seed/inspect, so a prior test's leftovers can't collide.
        DB::table('events')->delete();
        DB::table('press_releases')->delete();
        DB::table('downloads')->delete();
    }

    /**
     * Enable a module for the current tenant. Two things are required for a
     * *specialty* module (default_install=false, e.g. events/press_releases)
     * to pass `Settings::isModuleEnabled()` when running inside a real
     * `$tenant->run()` context (unlike ApiContentScopingTestPhaseB, which
     * has no tenant() instance and short-circuits the sector gate): the
     * install-state mirror row AND a `module_sector` pivot row for this
     * tenant's sector, or `Tenant::sectorAllowsModule()` fails closed.
     */
    private function enableModule(string $key, string $sectorKey = 'cooperative'): void
    {
        AppSetting::query()->updateOrCreate(['key' => "modules.{$key}"], ['value_bool' => true]);

        $sector = \App\Models\Sector::where('key', $sectorKey)->first();
        if ($sector) {
            \App\Models\ModuleSector::updateOrCreate(['sector_id' => $sector->id, 'module_key' => $key], []);
        }

        Settings::flushCache();
    }

    private function invokeVersionHash(HomeFeedService $service): string
    {
        $method = new ReflectionMethod($service, 'versionHash');
        $method->setAccessible(true);

        return $method->invoke($service);
    }

    public function test_version_hash_differs_between_master_and_suborg_context(): void
    {
        $tenant = $this->createTestTenant();
        $tenant->update(['max_suborgs' => 5]);
        $tenant->run(function () {
            $this->travelTo(now());
            $this->freshContent();
            $uae = SubOrg::create(['slug' => 'uae', 'name_en' => 'UAE', 'status' => 'active']);
            News::factory()->published()->create(['sub_org_id' => null]);

            $service = app(HomeFeedService::class);

            SubOrgContext::clear();
            $masterHash = $this->invokeVersionHash($service);

            SubOrgContext::set($uae->fresh());
            $uaeHash = $this->invokeVersionHash($service);

            $this->assertNotSame($masterHash, $uaeHash);
        });
    }

    public function test_build_does_not_serve_masters_cached_feed_to_a_suborg_viewer(): void
    {
        $tenant = $this->createTestTenant();
        $tenant->update(['max_suborgs' => 5]);
        $tenant->run(function () {
            $this->travelTo(now());
            $this->freshContent();
            $uae = SubOrg::create(['slug' => 'uae', 'name_en' => 'UAE', 'status' => 'active']);
            $jpn = SubOrg::create(['slug' => 'jpn', 'name_en' => 'Japan', 'status' => 'active']);

            News::factory()->published()->create(['sub_org_id' => null, 'title_en' => 'Master news']);
            News::factory()->published()->create(['sub_org_id' => $uae->id, 'title_en' => 'UAE news']);
            News::factory()->published()->create(['sub_org_id' => $jpn->id, 'title_en' => 'Japan news']);

            // A real, authenticated viewer bypasses the guest-browsing gate
            // (Settings::isGuestBrowsingEnabled() defaults false, which would
            // otherwise null out latest_news for an anonymous viewer -- not
            // what this test is about).
            $viewer = User::factory()->create();

            $service = app(HomeFeedService::class);

            SubOrgContext::clear();
            $masterFeed = $service->build('en', $viewer);
            $masterTitles = collect($masterFeed['data']['latest_news'])->pluck('title')->all();
            $this->assertEqualsCanonicalizing(['Master news', 'UAE news', 'Japan news'], $masterTitles);

            SubOrgContext::set($uae->fresh());
            $uaeFeed = $service->build('en', $viewer);
            $uaeTitles = collect($uaeFeed['data']['latest_news'])->pluck('title')->all();

            $this->assertEqualsCanonicalizing(['Master news', 'UAE news'], $uaeTitles);
            $this->assertNotContains('Japan news', $uaeTitles);

            // The mobile client keys its local cache on the ETag -- two
            // different visibility sets must never collide on the same one.
            $this->assertNotSame($masterFeed['etag'], $uaeFeed['etag']);
        });
    }

    public function test_zero_impact_when_no_active_suborg(): void
    {
        $tenant = $this->createTestTenant();
        $tenant->run(function () {
            SubOrgContext::clear();

            $service = app(HomeFeedService::class);
            $hash = $this->invokeVersionHash($service);

            // 'master' is the reduction used when current_sub_org() is null
            // -- proves the no-suborg path still resolves (doesn't error)
            // and is deterministic.
            $this->assertNotEmpty($hash);
            $this->assertSame($hash, $this->invokeVersionHash($service));
        });
    }

    /**
     * Task 21: before this task, `downloads` (and 5 other Phase B tables)
     * were absent from versionHash()'s $parts array, so an admin publishing
     * a new Download would NOT bust the outer home-feed cache key -- a
     * viewer could see a stale feed for up to CACHE_TTL_SECONDS even though
     * `downloads` itself isn't a home-feed section (§4 of the Phase B plan
     * calls this "up to 5 min home-feed staleness for edits to newly-scoped
     * models", distinct from the suborg-leak issue Task 9 already covers
     * structurally). Forgets the 5-second version memoization key between
     * the two invocations so this test isn't at the mercy of wall-clock
     * timing.
     */
    public function test_version_hash_changes_when_a_download_row_is_added(): void
    {
        $tenant = $this->createTestTenant();
        $tenant->run(function () {
            $this->travelTo(now());
            $this->freshContent();
            SubOrgContext::clear();

            $service = app(HomeFeedService::class);
            $hashBefore = $this->invokeVersionHash($service);

            Download::factory()->published()->create(['title_en' => 'New download']);
            TenantCache::forget('app.home.v1:version:master');

            $hashAfter = $this->invokeVersionHash($service);

            $this->assertNotSame($hashBefore, $hashAfter);
        });
    }

    /**
     * Task 21: `Event`/`PressRelease` are the two Phase B (Tasks 14-15)
     * models that actually flow into the home feed (`upcoming_events`,
     * `latest_press_releases`), so this mirrors
     * `test_build_does_not_serve_masters_cached_feed_to_a_suborg_viewer`
     * above with News+Event+PressRelease as the 3-owner seed (board_members
     * is intentionally excluded -- it is explicitly NOT suborg-scoped per
     * the Phase B plan §1.2). Proves the whole chain -- BelongsToSubOrg's
     * global scope (Tasks 14-15) + EventBoard/PressRoom's own suborg-
     * dimensioned cache keys (also Tasks 14-15) + this file's outer
     * HomeFeedService cache key (Task 9) -- composes correctly end to end:
     * a suborg viewer never sees a sibling's events/press releases, and
     * never gets served the master's cached feed.
     */
    public function test_build_scopes_events_and_press_releases_for_a_suborg_viewer(): void
    {
        $tenant = $this->createTestTenant();
        $tenant->update(['max_suborgs' => 5]);
        $tenant->run(function () {
            $this->travelTo(now());
            $this->freshContent();
            $this->enableModule('events');
            $this->enableModule('press_releases');

            $uae = SubOrg::create(['slug' => 'uae', 'name_en' => 'UAE', 'status' => 'active']);
            $jpn = SubOrg::create(['slug' => 'jpn', 'name_en' => 'Japan', 'status' => 'active']);

            News::factory()->published()->create(['sub_org_id' => null, 'title_en' => 'Master news']);
            News::factory()->published()->create(['sub_org_id' => $uae->id, 'title_en' => 'UAE news']);
            News::factory()->published()->create(['sub_org_id' => $jpn->id, 'title_en' => 'Japan news']);

            EventModel::factory()->published()->create(['sub_org_id' => null, 'title_en' => 'Master event']);
            EventModel::factory()->published()->create(['sub_org_id' => $uae->id, 'title_en' => 'UAE event']);
            EventModel::factory()->published()->create(['sub_org_id' => $jpn->id, 'title_en' => 'Japan event']);

            PressRelease::factory()->published()->create(['sub_org_id' => null, 'title_en' => 'Master press release']);
            PressRelease::factory()->published()->create(['sub_org_id' => $uae->id, 'title_en' => 'UAE press release']);
            PressRelease::factory()->published()->create(['sub_org_id' => $jpn->id, 'title_en' => 'Japan press release']);

            $viewer = User::factory()->create();
            $service = app(HomeFeedService::class);

            SubOrgContext::clear();
            $masterFeed = $service->build('en', $viewer);
            $masterEventTitles = collect($masterFeed['data']['upcoming_events'])->pluck('title')->all();
            $masterPrTitles = collect($masterFeed['data']['latest_press_releases'])->pluck('title')->all();
            $this->assertEqualsCanonicalizing(['Master event', 'UAE event', 'Japan event'], $masterEventTitles);
            $this->assertEqualsCanonicalizing(['Master press release', 'UAE press release', 'Japan press release'], $masterPrTitles);

            SubOrgContext::set($uae->fresh());
            $uaeFeed = $service->build('en', $viewer);
            $uaeEventTitles = collect($uaeFeed['data']['upcoming_events'])->pluck('title')->all();
            $uaePrTitles = collect($uaeFeed['data']['latest_press_releases'])->pluck('title')->all();

            $this->assertEqualsCanonicalizing(['Master event', 'UAE event'], $uaeEventTitles);
            $this->assertNotContains('Japan event', $uaeEventTitles);
            $this->assertEqualsCanonicalizing(['Master press release', 'UAE press release'], $uaePrTitles);
            $this->assertNotContains('Japan press release', $uaePrTitles);

            // Same ETag-collision proof as the News-only test above, now
            // also covering the Phase B sections mixed into the same feed.
            $this->assertNotSame($masterFeed['etag'], $uaeFeed['etag']);
        });
    }
}
