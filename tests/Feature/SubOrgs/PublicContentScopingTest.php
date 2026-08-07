<?php

namespace Tests\Feature\SubOrgs;

use App\Models\News;
use App\Models\Notice;
use App\Models\SubOrg;
use App\Services\PublicSite\Newsroom;
use App\Services\PublicSite\NoticeBoard;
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
 * Task 8 (Sub-Orgs SP1 Phase A): the PUBLIC read services (Newsroom,
 * NoticeBoard) must render gate-scoped results when a suborg context is
 * active, and must never serve a suborg a cached list that was computed for
 * the master (or a different suborg) context. Both services already query
 * via the Eloquent News/Notice models (Tasks 6-7's global scope), so the
 * only functional gap is the TenantCache cache key: it must carry the
 * current_sub_org()?->id dimension, or two contexts sharing the same
 * "version" timestamp (very plausible -- see the frozen-clock setup below)
 * would collide on the same cache entry and leak the wrong data.
 */
class PublicContentScopingTest extends TestCase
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

    /** See NewsSubOrgScopingTest::freshNews() for why this is needed. */
    private function freshContent(): void
    {
        DB::table('sub_orgs')->delete();
        DB::table('sub_org_sharing_policies')->delete();
        News::withoutGlobalScopes()->delete();
        Notice::withoutGlobalScopes()->delete();
    }

    private function invokeCacheKey(object $service, string $prefix, array $parts): string
    {
        $method = new ReflectionMethod($service, 'cacheKey');
        $method->setAccessible(true);

        return $method->invoke($service, $prefix, $parts);
    }

    /**
     * Seeds one published News + one published Notice per owner (master,
     * UAE, Japan), all under a frozen clock so their `updated_at` timestamps
     * are identical. This makes the services' "version" cache-key part
     * collide across contexts by construction -- exactly the condition
     * under which a cache key that lacks the suborg dimension would leak a
     * stale/wrong-scope list. Returns [$uae, $jpn].
     */
    private function seedMasterUaeJapanContent(): array
    {
        $this->freshContent();

        $uae = SubOrg::create(['slug' => 'uae', 'name_en' => 'UAE', 'status' => 'active']);
        $jpn = SubOrg::create(['slug' => 'jpn', 'name_en' => 'Japan', 'status' => 'active']);

        News::factory()->published()->create(['sub_org_id' => null, 'title_en' => 'Master news']);
        News::factory()->published()->create(['sub_org_id' => $uae->id, 'title_en' => 'UAE news']);
        News::factory()->published()->create(['sub_org_id' => $jpn->id, 'title_en' => 'Japan news']);

        Notice::factory()->create([
            'sub_org_id' => null,
            'title_en' => 'Master notice',
            'publish_status' => 'published',
            'published_at' => now(),
        ]);
        Notice::factory()->create([
            'sub_org_id' => $uae->id,
            'title_en' => 'UAE notice',
            'publish_status' => 'published',
            'published_at' => now(),
        ]);
        Notice::factory()->create([
            'sub_org_id' => $jpn->id,
            'title_en' => 'Japan notice',
            'publish_status' => 'published',
            'published_at' => now(),
        ]);

        return [$uae, $jpn];
    }

    public function test_no_active_suborg_returns_all_news_and_notices(): void
    {
        $tenant = $this->createTestTenant();
        $tenant->update(['max_suborgs' => 5]);
        $tenant->run(function () {
            $this->travelTo(now());
            $this->seedMasterUaeJapanContent();

            SubOrgContext::clear();

            $newsTitles = array_column((new Newsroom)->listNews('en')['items'], 'title');
            $this->assertEqualsCanonicalizing(['Master news', 'UAE news', 'Japan news'], $newsTitles);

            $noticeTitles = array_column((new NoticeBoard)->listNotices('en')['items'], 'title');
            $this->assertEqualsCanonicalizing(['Master notice', 'UAE notice', 'Japan notice'], $noticeTitles);
        });
    }

    public function test_uae_context_returns_master_and_uae_news_but_not_japan(): void
    {
        $tenant = $this->createTestTenant();
        $tenant->update(['max_suborgs' => 5]);
        $tenant->run(function () {
            $this->travelTo(now());
            [$uae] = $this->seedMasterUaeJapanContent();

            SubOrgContext::set($uae->fresh());

            $titles = array_column((new Newsroom)->listNews('en')['items'], 'title');
            $this->assertEqualsCanonicalizing(['Master news', 'UAE news'], $titles);
            $this->assertNotContains('Japan news', $titles);
        });
    }

    public function test_uae_context_returns_master_and_uae_notices_but_not_japan(): void
    {
        $tenant = $this->createTestTenant();
        $tenant->update(['max_suborgs' => 5]);
        $tenant->run(function () {
            $this->travelTo(now());
            [$uae] = $this->seedMasterUaeJapanContent();

            SubOrgContext::set($uae->fresh());

            $titles = array_column((new NoticeBoard)->listNotices('en')['items'], 'title');
            $this->assertEqualsCanonicalizing(['Master notice', 'UAE notice'], $titles);
            $this->assertNotContains('Japan notice', $titles);
        });
    }

    /**
     * Regression test for the caching gap: prime the cache under the master
     * (no-context) view first, then switch to the UAE viewer within the same
     * process/array-cache instance and call the exact same method again. If
     * the cache key does not carry the suborg dimension, and the "version"
     * timestamp collides (guaranteed here by the frozen clock), the UAE call
     * hits the master's cache entry and wrongly returns Japan's news too.
     */
    public function test_newsroom_does_not_serve_masters_cached_list_to_a_suborg_viewer(): void
    {
        $tenant = $this->createTestTenant();
        $tenant->update(['max_suborgs' => 5]);
        $tenant->run(function () {
            $this->travelTo(now());
            [$uae] = $this->seedMasterUaeJapanContent();

            SubOrgContext::clear();
            $masterTitles = array_column((new Newsroom)->listNews('en')['items'], 'title');
            $this->assertEqualsCanonicalizing(['Master news', 'UAE news', 'Japan news'], $masterTitles);

            SubOrgContext::set($uae->fresh());
            $uaeTitles = array_column((new Newsroom)->listNews('en')['items'], 'title');

            $this->assertEqualsCanonicalizing(['Master news', 'UAE news'], $uaeTitles);
            $this->assertNotContains('Japan news', $uaeTitles);
        });
    }

    /** Same regression as above, for NoticeBoard (also exercises its extra "latest_version" cache key). */
    public function test_noticeboard_does_not_serve_masters_cached_list_to_a_suborg_viewer(): void
    {
        $tenant = $this->createTestTenant();
        $tenant->update(['max_suborgs' => 5]);
        $tenant->run(function () {
            $this->travelTo(now());
            [$uae] = $this->seedMasterUaeJapanContent();

            SubOrgContext::clear();
            $masterTitles = array_column((new NoticeBoard)->listNotices('en')['items'], 'title');
            $this->assertEqualsCanonicalizing(['Master notice', 'UAE notice', 'Japan notice'], $masterTitles);

            SubOrgContext::set($uae->fresh());
            $uaeTitles = array_column((new NoticeBoard)->listNotices('en')['items'], 'title');

            $this->assertEqualsCanonicalizing(['Master notice', 'UAE notice'], $uaeTitles);
            $this->assertNotContains('Japan notice', $uaeTitles);
        });
    }

    public function test_newsroom_cache_key_differs_between_master_and_suborg_context(): void
    {
        $tenant = $this->createTestTenant();
        $tenant->update(['max_suborgs' => 5]);
        $tenant->run(function () {
            $this->travelTo(now());
            [$uae] = $this->seedMasterUaeJapanContent();
            $newsroom = new Newsroom;

            SubOrgContext::clear();
            $masterKey = $this->invokeCacheKey($newsroom, 'news_index', ['locale' => 'en']);

            SubOrgContext::set($uae->fresh());
            $uaeKey = $this->invokeCacheKey($newsroom, 'news_index', ['locale' => 'en']);

            $this->assertNotSame($masterKey, $uaeKey);
        });
    }

    public function test_noticeboard_cache_key_differs_between_master_and_suborg_context(): void
    {
        $tenant = $this->createTestTenant();
        $tenant->update(['max_suborgs' => 5]);
        $tenant->run(function () {
            $this->travelTo(now());
            [$uae] = $this->seedMasterUaeJapanContent();
            $noticeBoard = new NoticeBoard;

            SubOrgContext::clear();
            $masterKey = $this->invokeCacheKey($noticeBoard, 'notices_index', ['locale' => 'en']);

            SubOrgContext::set($uae->fresh());
            $uaeKey = $this->invokeCacheKey($noticeBoard, 'notices_index', ['locale' => 'en']);

            $this->assertNotSame($masterKey, $uaeKey);
        });
    }
}
