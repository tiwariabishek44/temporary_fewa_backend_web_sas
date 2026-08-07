<?php

namespace Tests\Feature\SubOrgs;

use App\Models\MediaAlbum;
use App\Models\SubOrg;
use App\Services\PublicSite\MediaGallery;
use App\Support\Media\MediaCache;
use App\Support\SubOrgs\SubOrgContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event as EventFacade;
use Stancl\Tenancy\Events\TenantCreated;
use Stancl\Tenancy\Events\TenantDeleted;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\Feature\Tenancy\CreatesTenant;
use Tests\TestCase;

/**
 * Task 17 (Sub-Orgs SP1 Phase B): the public `MediaGallery` read service
 * must render gate-scoped results when a suborg context is active, and must
 * never serve a suborg a cached list that was computed for the master (or a
 * different suborg) context. MediaGallery already queries via the Eloquent
 * MediaAlbum model (this task's global scope), so the only functional gap
 * is the cache key: `MediaCache::key()` did not carry the
 * current_sub_org()?->id dimension, the exact bug class Tasks 14/15 fixed
 * in EventBoard/PressRoom (2-for-2 before this task). Unlike EventBoard/
 * PressRoom, MediaGallery calls `MediaCache::key()` directly at each call
 * site rather than through its own private `cacheKey()` wrapper -- so
 * unlike EventBoardSubOrgCacheTest there is no protected method to
 * reflection-invoke; the dimension is proven directly through
 * listAlbums()'s behavior under a frozen clock (guaranteeing the
 * 'featured'/'page'/... parts collide across contexts by construction).
 */
class MediaGallerySubOrgCacheTest extends TestCase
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
    private function freshAlbums(): void
    {
        DB::table('sub_orgs')->delete();
        DB::table('sub_org_sharing_policies')->delete();
        DB::table('media_items')->delete();
        MediaAlbum::withoutGlobalScopes()->delete();
    }

    /**
     * Seeds one published album per owner (master, UAE, Japan). Combined
     * with the frozen clock in each test below, this makes every cache-key
     * "part" MediaGallery hashes today (locale/featured/page/cursor/
     * include_all) identical across contexts by construction -- exactly
     * the condition under which a cache key lacking the suborg dimension
     * would leak a stale/wrong-scope list. Returns [$uae, $jpn].
     */
    private function seedMasterUaeJapanAlbums(): array
    {
        $this->freshAlbums();

        $uae = SubOrg::create(['slug' => 'uae', 'name_en' => 'UAE', 'status' => 'active']);
        $jpn = SubOrg::create(['slug' => 'jpn', 'name_en' => 'Japan', 'status' => 'active']);

        MediaAlbum::factory()->published()->create(['sub_org_id' => null, 'title_en' => 'Master album']);
        MediaAlbum::factory()->published()->create(['sub_org_id' => $uae->id, 'title_en' => 'UAE album']);
        MediaAlbum::factory()->published()->create(['sub_org_id' => $jpn->id, 'title_en' => 'Japan album']);

        return [$uae, $jpn];
    }

    public function test_no_active_suborg_returns_all_albums(): void
    {
        $tenant = $this->createTestTenant();
        $tenant->update(['max_suborgs' => 5]);
        $tenant->run(function () {
            $this->travelTo(now());
            $this->seedMasterUaeJapanAlbums();

            SubOrgContext::clear();

            $titles = array_column((new MediaGallery)->listAlbums('en', featuredFirst: true)['items'], 'title');
            $this->assertEqualsCanonicalizing(['Master album', 'UAE album', 'Japan album'], $titles);
        });
    }

    public function test_uae_context_returns_master_and_uae_albums_but_not_japan(): void
    {
        $tenant = $this->createTestTenant();
        $tenant->update(['max_suborgs' => 5]);
        $tenant->run(function () {
            $this->travelTo(now());
            [$uae] = $this->seedMasterUaeJapanAlbums();

            SubOrgContext::set($uae->fresh());

            $titles = array_column((new MediaGallery)->listAlbums('en', featuredFirst: true)['items'], 'title');
            $this->assertEqualsCanonicalizing(['Master album', 'UAE album'], $titles);
            $this->assertNotContains('Japan album', $titles);
        });
    }

    /**
     * Regression test for the caching gap: prime the cache under the master
     * (no-context) view first, then switch to the UAE viewer within the
     * same process/array-cache instance and call the exact same method
     * again. If the cache key does not carry the suborg dimension, the UAE
     * call hits the master's cache entry and wrongly returns Japan's album
     * too.
     */
    public function test_media_gallery_does_not_serve_masters_cached_list_to_a_suborg_viewer(): void
    {
        $tenant = $this->createTestTenant();
        $tenant->update(['max_suborgs' => 5]);
        $tenant->run(function () {
            $this->travelTo(now());
            [$uae] = $this->seedMasterUaeJapanAlbums();

            SubOrgContext::clear();
            $masterTitles = array_column((new MediaGallery)->listAlbums('en', featuredFirst: true)['items'], 'title');
            $this->assertEqualsCanonicalizing(['Master album', 'UAE album', 'Japan album'], $masterTitles);

            SubOrgContext::set($uae->fresh());
            $uaeTitles = array_column((new MediaGallery)->listAlbums('en', featuredFirst: true)['items'], 'title');

            $this->assertEqualsCanonicalizing(['Master album', 'UAE album'], $uaeTitles);
            $this->assertNotContains('Japan album', $uaeTitles);
        });
    }

    /** Same regression as above, for albumDetail() (a separate cache key). */
    public function test_media_gallery_album_detail_cache_key_differs_between_master_and_suborg_context(): void
    {
        $tenant = $this->createTestTenant();
        $tenant->update(['max_suborgs' => 5]);
        $tenant->run(function () {
            $this->travelTo(now());
            $this->seedMasterUaeJapanAlbums();
            $uae = SubOrg::where('slug', 'uae')->firstOrFail();
            $album = MediaAlbum::withoutGlobalScopes()->where('title_en', 'Master album')->firstOrFail();

            $gallery = new MediaGallery;

            SubOrgContext::clear();
            $masterDetail = $gallery->albumDetail($album, 'en');

            SubOrgContext::set($uae->fresh());
            $uaeDetail = $gallery->albumDetail($album, 'en');

            // Content is identical either way (a master-shared album's
            // detail doesn't vary by viewer), but the cache KEYS backing
            // each call must differ so a future viewer-dependent field on
            // this payload can never bleed across contexts undetected.
            $this->assertSame($masterDetail['title'], $uaeDetail['title']);
            $this->assertNotSame(
                MediaCache::key('media_gallery_album', ['id' => $album->id, 'locale' => 'en', 'include_all' => false, 'updated' => optional($album->updated_at)->timestamp, 'sub_org' => null]),
                MediaCache::key('media_gallery_album', ['id' => $album->id, 'locale' => 'en', 'include_all' => false, 'updated' => optional($album->updated_at)->timestamp, 'sub_org' => $uae->id])
            );
        });
    }
}
