<?php

namespace Tests\Feature\SubOrgs;

use App\Models\PressRelease;
use App\Models\SubOrg;
use App\Services\PublicSite\PressRoom;
use App\Support\SubOrgs\SubOrgContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event as EventFacade;
use ReflectionMethod;
use Stancl\Tenancy\Events\TenantCreated;
use Stancl\Tenancy\Events\TenantDeleted;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\Feature\Tenancy\CreatesTenant;
use Tests\TestCase;

/**
 * Task 15 (Sub-Orgs SP1 Phase B): the public `PressRoom` read service must
 * render gate-scoped results when a suborg context is active, and must
 * never serve a suborg a cached list that was computed for the master (or a
 * different suborg) context. PressRoom already queries via the Eloquent
 * PressRelease model (Task 15's global scope), so the only functional gap
 * is the TenantCache cache key: it must carry the current_sub_org()?->id
 * dimension, or two contexts sharing the same "version" timestamp (very
 * plausible -- see the frozen-clock setup below) would collide on the same
 * cache entry and leak the wrong data. Mirrors EventBoardSubOrgCacheTest's
 * technique exactly (itself mirroring PublicContentScopingTest), applied to
 * PressRoom -- the pre-existing bug §4 of the Phase B plan flagged for
 * EventBoard/PressRoom/MediaGallery/DownloadCenter.
 */
class PressRoomSubOrgCacheTest extends TestCase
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
    private function freshPressReleases(): void
    {
        DB::table('sub_orgs')->delete();
        DB::table('sub_org_sharing_policies')->delete();
        PressRelease::withoutGlobalScopes()->delete();
    }

    private function invokeCacheKey(object $service, string $prefix, array $parts): string
    {
        $method = new ReflectionMethod($service, 'cacheKey');
        $method->setAccessible(true);

        return $method->invoke($service, $prefix, $parts);
    }

    /**
     * Seeds one published PressRelease per owner (master, UAE, Japan) under
     * a frozen clock so their `updated_at` timestamps are identical. This
     * makes PressRoom's "version" cache-key part collide across contexts by
     * construction -- exactly the condition under which a cache key that
     * lacks the suborg dimension would leak a stale/wrong-scope list.
     * Returns [$uae, $jpn].
     */
    private function seedMasterUaeJapanPressReleases(): array
    {
        $this->freshPressReleases();

        $uae = SubOrg::create(['slug' => 'uae', 'name_en' => 'UAE', 'status' => 'active']);
        $jpn = SubOrg::create(['slug' => 'jpn', 'name_en' => 'Japan', 'status' => 'active']);

        PressRelease::factory()->published()->create(['sub_org_id' => null, 'title_en' => 'Master press release']);
        PressRelease::factory()->published()->create(['sub_org_id' => $uae->id, 'title_en' => 'UAE press release']);
        PressRelease::factory()->published()->create(['sub_org_id' => $jpn->id, 'title_en' => 'Japan press release']);

        return [$uae, $jpn];
    }

    public function test_no_active_suborg_returns_all_press_releases(): void
    {
        $tenant = $this->createTestTenant();
        $tenant->update(['max_suborgs' => 5]);
        $tenant->run(function () {
            $this->travelTo(now());
            $this->seedMasterUaeJapanPressReleases();

            SubOrgContext::clear();

            $titles = array_column((new PressRoom)->listPressReleases('en')['items'], 'title');
            $this->assertEqualsCanonicalizing(['Master press release', 'UAE press release', 'Japan press release'], $titles);
        });
    }

    public function test_uae_context_returns_master_and_uae_press_releases_but_not_japan(): void
    {
        $tenant = $this->createTestTenant();
        $tenant->update(['max_suborgs' => 5]);
        $tenant->run(function () {
            $this->travelTo(now());
            [$uae] = $this->seedMasterUaeJapanPressReleases();

            SubOrgContext::set($uae->fresh());

            $titles = array_column((new PressRoom)->listPressReleases('en')['items'], 'title');
            $this->assertEqualsCanonicalizing(['Master press release', 'UAE press release'], $titles);
            $this->assertNotContains('Japan press release', $titles);
        });
    }

    /**
     * Regression test for the caching gap: prime the cache under the master
     * (no-context) view first, then switch to the UAE viewer within the same
     * process/array-cache instance and call the exact same method again. If
     * the cache key does not carry the suborg dimension, and the "version"
     * timestamp collides (guaranteed here by the frozen clock), the UAE call
     * hits the master's cache entry and wrongly returns Japan's press
     * release too.
     */
    public function test_pressroom_does_not_serve_masters_cached_list_to_a_suborg_viewer(): void
    {
        $tenant = $this->createTestTenant();
        $tenant->update(['max_suborgs' => 5]);
        $tenant->run(function () {
            $this->travelTo(now());
            [$uae] = $this->seedMasterUaeJapanPressReleases();

            SubOrgContext::clear();
            $masterTitles = array_column((new PressRoom)->listPressReleases('en')['items'], 'title');
            $this->assertEqualsCanonicalizing(['Master press release', 'UAE press release', 'Japan press release'], $masterTitles);

            SubOrgContext::set($uae->fresh());
            $uaeTitles = array_column((new PressRoom)->listPressReleases('en')['items'], 'title');

            $this->assertEqualsCanonicalizing(['Master press release', 'UAE press release'], $uaeTitles);
            $this->assertNotContains('Japan press release', $uaeTitles);
        });
    }

    /** Same regression as above, for listLatest() (a separate cache key / query path). */
    public function test_pressroom_list_latest_does_not_serve_masters_cached_list_to_a_suborg_viewer(): void
    {
        $tenant = $this->createTestTenant();
        $tenant->update(['max_suborgs' => 5]);
        $tenant->run(function () {
            $this->travelTo(now());
            [$uae] = $this->seedMasterUaeJapanPressReleases();

            SubOrgContext::clear();
            $masterTitles = array_column((new PressRoom)->listLatest('en'), 'title');
            $this->assertEqualsCanonicalizing(['Master press release', 'UAE press release', 'Japan press release'], $masterTitles);

            SubOrgContext::set($uae->fresh());
            $uaeTitles = array_column((new PressRoom)->listLatest('en'), 'title');

            $this->assertEqualsCanonicalizing(['Master press release', 'UAE press release'], $uaeTitles);
            $this->assertNotContains('Japan press release', $uaeTitles);
        });
    }

    public function test_pressroom_cache_key_differs_between_master_and_suborg_context(): void
    {
        $tenant = $this->createTestTenant();
        $tenant->update(['max_suborgs' => 5]);
        $tenant->run(function () {
            $this->travelTo(now());
            [$uae] = $this->seedMasterUaeJapanPressReleases();
            $pressRoom = new PressRoom;

            SubOrgContext::clear();
            $masterKey = $this->invokeCacheKey($pressRoom, 'pr_index', ['locale' => 'en']);

            SubOrgContext::set($uae->fresh());
            $uaeKey = $this->invokeCacheKey($pressRoom, 'pr_index', ['locale' => 'en']);

            $this->assertNotSame($masterKey, $uaeKey);
        });
    }
}
