<?php

namespace Tests\Feature\SubOrgs;

use App\Models\Event;
use App\Models\SubOrg;
use App\Services\PublicSite\EventBoard;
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
 * Task 14 (Sub-Orgs SP1 Phase B): the public `EventBoard` read service must
 * render gate-scoped results when a suborg context is active, and must never
 * serve a suborg a cached list that was computed for the master (or a
 * different suborg) context. EventBoard already queries via the Eloquent
 * Event model (Task 14's global scope), so the only functional gap is the
 * TenantCache cache key: it must carry the current_sub_org()?->id dimension,
 * or two contexts sharing the same "version" timestamp (very plausible --
 * see the frozen-clock setup below) would collide on the same cache entry
 * and leak the wrong data. Mirrors PublicContentScopingTest's technique
 * exactly, applied to EventBoard (the pre-existing bug §4 of the Phase B
 * plan flagged for EventBoard/PressRoom/MediaGallery/DownloadCenter).
 */
class EventBoardSubOrgCacheTest extends TestCase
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
    private function freshEvents(): void
    {
        DB::table('sub_orgs')->delete();
        DB::table('sub_org_sharing_policies')->delete();
        Event::withoutGlobalScopes()->delete();
    }

    private function invokeCacheKey(object $service, string $prefix, array $parts): string
    {
        $method = new ReflectionMethod($service, 'cacheKey');
        $method->setAccessible(true);

        return $method->invoke($service, $prefix, $parts);
    }

    /**
     * Seeds one published, upcoming Event per owner (master, UAE, Japan)
     * under a frozen clock so their `updated_at` timestamps are identical.
     * This makes EventBoard's "version" cache-key part collide across
     * contexts by construction -- exactly the condition under which a cache
     * key that lacks the suborg dimension would leak a stale/wrong-scope
     * list. Returns [$uae, $jpn].
     */
    private function seedMasterUaeJapanEvents(): array
    {
        $this->freshEvents();

        $uae = SubOrg::create(['slug' => 'uae', 'name_en' => 'UAE', 'status' => 'active']);
        $jpn = SubOrg::create(['slug' => 'jpn', 'name_en' => 'Japan', 'status' => 'active']);

        Event::factory()->published()->create(['sub_org_id' => null, 'title_en' => 'Master event']);
        Event::factory()->published()->create(['sub_org_id' => $uae->id, 'title_en' => 'UAE event']);
        Event::factory()->published()->create(['sub_org_id' => $jpn->id, 'title_en' => 'Japan event']);

        return [$uae, $jpn];
    }

    public function test_no_active_suborg_returns_all_events(): void
    {
        $tenant = $this->createTestTenant();
        $tenant->update(['max_suborgs' => 5]);
        $tenant->run(function () {
            $this->travelTo(now());
            $this->seedMasterUaeJapanEvents();

            SubOrgContext::clear();

            $titles = array_column((new EventBoard)->listEvents('en')['items'], 'title');
            $this->assertEqualsCanonicalizing(['Master event', 'UAE event', 'Japan event'], $titles);
        });
    }

    public function test_uae_context_returns_master_and_uae_events_but_not_japan(): void
    {
        $tenant = $this->createTestTenant();
        $tenant->update(['max_suborgs' => 5]);
        $tenant->run(function () {
            $this->travelTo(now());
            [$uae] = $this->seedMasterUaeJapanEvents();

            SubOrgContext::set($uae->fresh());

            $titles = array_column((new EventBoard)->listEvents('en')['items'], 'title');
            $this->assertEqualsCanonicalizing(['Master event', 'UAE event'], $titles);
            $this->assertNotContains('Japan event', $titles);
        });
    }

    /**
     * Regression test for the caching gap: prime the cache under the master
     * (no-context) view first, then switch to the UAE viewer within the same
     * process/array-cache instance and call the exact same method again. If
     * the cache key does not carry the suborg dimension, and the "version"
     * timestamp collides (guaranteed here by the frozen clock), the UAE call
     * hits the master's cache entry and wrongly returns Japan's event too.
     */
    public function test_eventboard_does_not_serve_masters_cached_list_to_a_suborg_viewer(): void
    {
        $tenant = $this->createTestTenant();
        $tenant->update(['max_suborgs' => 5]);
        $tenant->run(function () {
            $this->travelTo(now());
            [$uae] = $this->seedMasterUaeJapanEvents();

            SubOrgContext::clear();
            $masterTitles = array_column((new EventBoard)->listEvents('en')['items'], 'title');
            $this->assertEqualsCanonicalizing(['Master event', 'UAE event', 'Japan event'], $masterTitles);

            SubOrgContext::set($uae->fresh());
            $uaeTitles = array_column((new EventBoard)->listEvents('en')['items'], 'title');

            $this->assertEqualsCanonicalizing(['Master event', 'UAE event'], $uaeTitles);
            $this->assertNotContains('Japan event', $uaeTitles);
        });
    }

    /** Same regression as above, for listUpcoming() (a separate cache key / query path). */
    public function test_eventboard_list_upcoming_does_not_serve_masters_cached_list_to_a_suborg_viewer(): void
    {
        $tenant = $this->createTestTenant();
        $tenant->update(['max_suborgs' => 5]);
        $tenant->run(function () {
            $this->travelTo(now());
            [$uae] = $this->seedMasterUaeJapanEvents();

            SubOrgContext::clear();
            $masterTitles = array_column((new EventBoard)->listUpcoming('en'), 'title');
            $this->assertEqualsCanonicalizing(['Master event', 'UAE event', 'Japan event'], $masterTitles);

            SubOrgContext::set($uae->fresh());
            $uaeTitles = array_column((new EventBoard)->listUpcoming('en'), 'title');

            $this->assertEqualsCanonicalizing(['Master event', 'UAE event'], $uaeTitles);
            $this->assertNotContains('Japan event', $uaeTitles);
        });
    }

    public function test_eventboard_cache_key_differs_between_master_and_suborg_context(): void
    {
        $tenant = $this->createTestTenant();
        $tenant->update(['max_suborgs' => 5]);
        $tenant->run(function () {
            $this->travelTo(now());
            [$uae] = $this->seedMasterUaeJapanEvents();
            $eventBoard = new EventBoard;

            SubOrgContext::clear();
            $masterKey = $this->invokeCacheKey($eventBoard, 'events_index', ['locale' => 'en']);

            SubOrgContext::set($uae->fresh());
            $uaeKey = $this->invokeCacheKey($eventBoard, 'events_index', ['locale' => 'en']);

            $this->assertNotSame($masterKey, $uaeKey);
        });
    }
}
