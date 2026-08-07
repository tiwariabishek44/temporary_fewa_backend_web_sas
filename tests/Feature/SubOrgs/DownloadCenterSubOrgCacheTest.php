<?php

namespace Tests\Feature\SubOrgs;

use App\Models\Download;
use App\Models\SubOrg;
use App\Services\PublicSite\DownloadCenter;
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
 * Task 18 (Sub-Orgs SP1 Phase B): the public `DownloadCenter` read service
 * must render gate-scoped results when a suborg context is active, and must
 * never serve a suborg a cached list that was computed for the master (or a
 * different suborg) context. DownloadCenter already queries via the
 * Eloquent Download model (Task 18's global scope), so the only functional
 * gap is the TenantCache cache key: it must carry the current_sub_org()?->id
 * dimension, or two contexts sharing the same "version" timestamp (very
 * plausible -- see the frozen-clock setup below) would collide on the same
 * cache entry and leak the wrong data. Mirrors EventBoardSubOrgCacheTest's
 * technique exactly, applied to DownloadCenter (the pre-existing bug §4 of
 * the Phase B plan flagged for EventBoard/PressRoom/MediaGallery/
 * DownloadCenter -- this is the fourth and final confirmed instance).
 */
class DownloadCenterSubOrgCacheTest extends TestCase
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
    private function freshDownloads(): void
    {
        DB::table('sub_orgs')->delete();
        DB::table('sub_org_sharing_policies')->delete();
        Download::withoutGlobalScopes()->delete();
    }

    private function invokeCacheKey(object $service, string $prefix, array $parts): string
    {
        $method = new ReflectionMethod($service, 'cacheKey');
        $method->setAccessible(true);

        return $method->invoke($service, $prefix, $parts);
    }

    /**
     * Seeds one published Download per owner (master, UAE, Japan) under a
     * frozen clock so their `updated_at` timestamps are identical. This
     * makes DownloadCenter's "version" cache-key part collide across
     * contexts by construction -- exactly the condition under which a cache
     * key that lacks the suborg dimension would leak a stale/wrong-scope
     * list. Returns [$uae, $jpn].
     */
    private function seedMasterUaeJapanDownloads(): array
    {
        $this->freshDownloads();

        $uae = SubOrg::create(['slug' => 'uae', 'name_en' => 'UAE', 'status' => 'active']);
        $jpn = SubOrg::create(['slug' => 'jpn', 'name_en' => 'Japan', 'status' => 'active']);

        Download::factory()->published()->create(['sub_org_id' => null, 'title_en' => 'Master download']);
        Download::factory()->published()->create(['sub_org_id' => $uae->id, 'title_en' => 'UAE download']);
        Download::factory()->published()->create(['sub_org_id' => $jpn->id, 'title_en' => 'Japan download']);

        return [$uae, $jpn];
    }

    public function test_no_active_suborg_returns_all_downloads(): void
    {
        $tenant = $this->createTestTenant();
        $tenant->update(['max_suborgs' => 5]);
        $tenant->run(function () {
            $this->travelTo(now());
            $this->seedMasterUaeJapanDownloads();

            SubOrgContext::clear();

            $titles = array_column((new DownloadCenter)->listDownloads('en')['items'], 'title');
            $this->assertEqualsCanonicalizing(['Master download', 'UAE download', 'Japan download'], $titles);
        });
    }

    public function test_uae_context_returns_master_and_uae_downloads_but_not_japan(): void
    {
        $tenant = $this->createTestTenant();
        $tenant->update(['max_suborgs' => 5]);
        $tenant->run(function () {
            $this->travelTo(now());
            [$uae] = $this->seedMasterUaeJapanDownloads();

            SubOrgContext::set($uae->fresh());

            $titles = array_column((new DownloadCenter)->listDownloads('en')['items'], 'title');
            $this->assertEqualsCanonicalizing(['Master download', 'UAE download'], $titles);
            $this->assertNotContains('Japan download', $titles);
        });
    }

    /**
     * Regression test for the caching gap: prime the cache under the master
     * (no-context) view first, then switch to the UAE viewer within the same
     * process/array-cache instance and call the exact same method again. If
     * the cache key does not carry the suborg dimension, and the "version"
     * timestamp collides (guaranteed here by the frozen clock), the UAE call
     * hits the master's cache entry and wrongly returns Japan's download too.
     */
    public function test_downloadcenter_does_not_serve_masters_cached_list_to_a_suborg_viewer(): void
    {
        $tenant = $this->createTestTenant();
        $tenant->update(['max_suborgs' => 5]);
        $tenant->run(function () {
            $this->travelTo(now());
            [$uae] = $this->seedMasterUaeJapanDownloads();

            SubOrgContext::clear();
            $masterTitles = array_column((new DownloadCenter)->listDownloads('en')['items'], 'title');
            $this->assertEqualsCanonicalizing(['Master download', 'UAE download', 'Japan download'], $masterTitles);

            SubOrgContext::set($uae->fresh());
            $uaeTitles = array_column((new DownloadCenter)->listDownloads('en')['items'], 'title');

            $this->assertEqualsCanonicalizing(['Master download', 'UAE download'], $uaeTitles);
            $this->assertNotContains('Japan download', $uaeTitles);
        });
    }

    /** Same regression as above, for listLatest() (a separate cache key / query path). */
    public function test_downloadcenter_list_latest_does_not_serve_masters_cached_list_to_a_suborg_viewer(): void
    {
        $tenant = $this->createTestTenant();
        $tenant->update(['max_suborgs' => 5]);
        $tenant->run(function () {
            $this->travelTo(now());
            [$uae] = $this->seedMasterUaeJapanDownloads();

            SubOrgContext::clear();
            $masterTitles = array_column((new DownloadCenter)->listLatest('en'), 'title');
            $this->assertEqualsCanonicalizing(['Master download', 'UAE download', 'Japan download'], $masterTitles);

            SubOrgContext::set($uae->fresh());
            $uaeTitles = array_column((new DownloadCenter)->listLatest('en'), 'title');

            $this->assertEqualsCanonicalizing(['Master download', 'UAE download'], $uaeTitles);
            $this->assertNotContains('Japan download', $uaeTitles);
        });
    }

    public function test_downloadcenter_cache_key_differs_between_master_and_suborg_context(): void
    {
        $tenant = $this->createTestTenant();
        $tenant->update(['max_suborgs' => 5]);
        $tenant->run(function () {
            $this->travelTo(now());
            [$uae] = $this->seedMasterUaeJapanDownloads();
            $downloadCenter = new DownloadCenter;

            SubOrgContext::clear();
            $masterKey = $this->invokeCacheKey($downloadCenter, 'downloads_index', ['locale' => 'en']);

            SubOrgContext::set($uae->fresh());
            $uaeKey = $this->invokeCacheKey($downloadCenter, 'downloads_index', ['locale' => 'en']);

            $this->assertNotSame($masterKey, $uaeKey);
        });
    }
}
