<?php

namespace Tests\Feature\SubOrgs;

use App\Models\AdBanner;
use App\Models\AnnouncementBanner;
use App\Models\AppSetting;
use App\Models\Banner;
use App\Models\BannerSlot;
use App\Models\BannerSlotAssignment;
use App\Models\Download;
use App\Models\Event;
use App\Models\File;
use App\Models\MediaAlbum;
use App\Models\PressRelease;
use App\Models\SubOrg;
use App\Support\Settings\Settings;
use App\Support\SubOrgs\SubOrgContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Stancl\Tenancy\Middleware\InitializeTenancyByDomainOrSubdomain;
use Stancl\Tenancy\Middleware\PreventAccessFromCentralDomains;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * Task 20 (Sub-Orgs SP1 Phase B): API-layer verification for the six Phase B
 * content models scoped in Tasks 14-19 (Event, PressRelease, Download,
 * MediaAlbum, Banner/`app_slider`, AnnouncementBanner, AdBanner). Mirrors
 * `ApiContentScopingTest` (Task 9, Phase A) exactly: drives the real
 * `/api/v1/*` route through the (stripped) tenant-api middleware group with
 * the `X-Sub-Org` dev/test header, and asserts a gate-scoped payload
 * (master + own suborg, never a sibling suborg) vs the unscoped payload
 * (no header -> every owner's rows).
 *
 * Per the Phase B plan (`docs/superpowers/plans/2026-07-06-suborgs-phaseB-
 * content-fanout.md` Task 20): `ResolveSubOrgFromHeader` is already wired at
 * the WHOLE tenant-api middleware group level (routes/tenant.php), so no new
 * middleware wiring was needed for these six models to pick up suborg
 * scoping at the API layer -- every controller below was verified (by
 * reading, see the subagent's report) to query its model or an
 * already-scoped `PublicSite` service, never a raw/bypassing query. This
 * test file is the promised HTTP-level proof of that, one model at a time.
 *
 * This test file also root-causes (does NOT fix here -- see
 * AdBannerApiTest/AppSliderTest/MediaAlbumApiTest for the actual fix) why
 * those three PRE-EXISTING, non-suborg API tests 404 in this worktree: the
 * test host (`http://localhost`, Laravel's default) is listed in
 * `tenancy.central_domains`, so `PreventAccessFromCentralDomains` aborts
 * with 404 for ANY plain `getJson('/api/v1/*')` call that doesn't strip it
 * -- exactly the same middleware gate this class strips below. That gate has
 * been in the tenant-api group since the ORIGINAL "multi-tenant foundation"
 * commit (62b5adf0), which predates Sub-Orgs Phase D entirely; Phase D only
 * swapped `InitializeTenancyByDomainOrSubdomain` for
 * `InitializeTenancyByNestedHost` (a thin wrapper that still resolves the
 * SAME stancl middleware via `app()` internally when no `Domain` row matches
 * the test host, so `withoutMiddleware` continues to work unchanged). This
 * is a test-setup gap that predates suborgs by months, not a Phase-D
 * regression -- confirmed not prod-affecting since real tenant traffic never
 * hits a central-domain host.
 */
class ApiContentScopingTestPhaseB extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutMiddleware([
            PreventAccessFromCentralDomains::class,
            InitializeTenancyByDomainOrSubdomain::class,
        ]);

        // See ApiContentScopingTest::setUp() -- a full getJson() request
        // through the (stripped) tenant route group reconnects the DB
        // mid-request, breaking RefreshTwoDatabases's per-test transaction
        // wrapping. Hard-delete every table this file touches at both ends
        // of every test.
        $this->cleanContentTables();

        Settings::flushCache();
    }

    protected function tearDown(): void
    {
        $this->cleanContentTables();
        SubOrgContext::clear();
        Settings::flushCache();
        parent::tearDown();
    }

    private function cleanContentTables(): void
    {
        DB::table('events')->delete();
        DB::table('press_releases')->delete();
        DB::table('downloads')->delete();
        DB::table('media_albums')->delete();
        DB::table('banners')->delete();
        DB::table('banner_slot_assignments')->delete();
        DB::table('banner_slots')->delete();
        DB::table('announcement_banners')->delete();
        DB::table('ad_banners')->delete();
        DB::table('sub_orgs')->delete();
    }

    private function installSuborgsModule(): void
    {
        AppSetting::query()->updateOrCreate(['key' => 'modules.suborgs'], ['value_bool' => true]);
        Settings::flushCache();
    }

    private function enableModule(string $key): void
    {
        AppSetting::query()->updateOrCreate(['key' => "modules.{$key}"], ['value_bool' => true]);
        Settings::flushCache();
    }

    /** @return array{0: SubOrg, 1: SubOrg} */
    private function seedUaeAndJapan(): array
    {
        $uae = SubOrg::withoutEvents(fn () => SubOrg::create(['slug' => 'uae', 'name_en' => 'UAE', 'status' => 'active']));
        $jpn = SubOrg::withoutEvents(fn () => SubOrg::create(['slug' => 'jpn', 'name_en' => 'Japan', 'status' => 'active']));

        return [$uae, $jpn];
    }

    // ── Event ─────────────────────────────────────────────────────────

    public function test_events_endpoint_scopes_to_master_and_named_suborg(): void
    {
        $this->installSuborgsModule();
        $this->enableModule('events');
        [$uae, $jpn] = $this->seedUaeAndJapan();

        Event::factory()->published()->create(['sub_org_id' => null, 'title_en' => 'Master event']);
        Event::factory()->published()->create(['sub_org_id' => $uae->id, 'title_en' => 'UAE event']);
        Event::factory()->published()->create(['sub_org_id' => $jpn->id, 'title_en' => 'Japan event']);

        $unscoped = $this->getJson('/api/v1/events');
        $unscoped->assertOk();
        $this->assertEqualsCanonicalizing(
            ['Master event', 'UAE event', 'Japan event'],
            collect($unscoped->json('data.items'))->pluck('title')->all()
        );

        $scoped = $this->getJson('/api/v1/events', ['X-Sub-Org' => 'uae']);
        $scoped->assertOk();
        $titles = collect($scoped->json('data.items'))->pluck('title')->all();
        $this->assertEqualsCanonicalizing(['Master event', 'UAE event'], $titles);
        $this->assertNotContains('Japan event', $titles);
    }

    // ── PressRelease ──────────────────────────────────────────────────

    public function test_press_releases_endpoint_scopes_to_master_and_named_suborg(): void
    {
        $this->installSuborgsModule();
        $this->enableModule('press_releases');
        [$uae, $jpn] = $this->seedUaeAndJapan();

        PressRelease::factory()->published()->create(['sub_org_id' => null, 'title_en' => 'Master press release']);
        PressRelease::factory()->published()->create(['sub_org_id' => $uae->id, 'title_en' => 'UAE press release']);
        PressRelease::factory()->published()->create(['sub_org_id' => $jpn->id, 'title_en' => 'Japan press release']);

        $unscoped = $this->getJson('/api/v1/press-releases');
        $unscoped->assertOk();
        $this->assertEqualsCanonicalizing(
            ['Master press release', 'UAE press release', 'Japan press release'],
            collect($unscoped->json('data.items'))->pluck('title')->all()
        );

        $scoped = $this->getJson('/api/v1/press-releases', ['X-Sub-Org' => 'uae']);
        $scoped->assertOk();
        $titles = collect($scoped->json('data.items'))->pluck('title')->all();
        $this->assertEqualsCanonicalizing(['Master press release', 'UAE press release'], $titles);
        $this->assertNotContains('Japan press release', $titles);
    }

    // ── Download ──────────────────────────────────────────────────────

    public function test_downloads_endpoint_scopes_to_master_and_named_suborg(): void
    {
        $this->installSuborgsModule();
        $this->enableModule('downloads');
        [$uae, $jpn] = $this->seedUaeAndJapan();

        Download::factory()->published()->create(['sub_org_id' => null, 'title_en' => 'Master download']);
        Download::factory()->published()->create(['sub_org_id' => $uae->id, 'title_en' => 'UAE download']);
        Download::factory()->published()->create(['sub_org_id' => $jpn->id, 'title_en' => 'Japan download']);

        $unscoped = $this->getJson('/api/v1/downloads');
        $unscoped->assertOk();
        $this->assertEqualsCanonicalizing(
            ['Master download', 'UAE download', 'Japan download'],
            collect($unscoped->json('data.items'))->pluck('title')->all()
        );

        $scoped = $this->getJson('/api/v1/downloads', ['X-Sub-Org' => 'uae']);
        $scoped->assertOk();
        $titles = collect($scoped->json('data.items'))->pluck('title')->all();
        $this->assertEqualsCanonicalizing(['Master download', 'UAE download'], $titles);
        $this->assertNotContains('Japan download', $titles);
    }

    // ── MediaAlbum ────────────────────────────────────────────────────

    public function test_media_albums_endpoint_scopes_to_master_and_named_suborg(): void
    {
        Storage::fake('public');
        $this->installSuborgsModule();
        // media_gallery is default_install=true (core) -- no explicit enable needed.
        [$uae, $jpn] = $this->seedUaeAndJapan();

        MediaAlbum::factory()->published()->create(['sub_org_id' => null, 'title_en' => 'Master album']);
        MediaAlbum::factory()->published()->create(['sub_org_id' => $uae->id, 'title_en' => 'UAE album']);
        MediaAlbum::factory()->published()->create(['sub_org_id' => $jpn->id, 'title_en' => 'Japan album']);

        $unscoped = $this->getJson('/api/v1/media/albums');
        $unscoped->assertOk();
        $this->assertEqualsCanonicalizing(
            ['Master album', 'UAE album', 'Japan album'],
            collect($unscoped->json('data.items'))->pluck('title')->all()
        );

        $scoped = $this->getJson('/api/v1/media/albums', ['X-Sub-Org' => 'uae']);
        $scoped->assertOk();
        $titles = collect($scoped->json('data.items'))->pluck('title')->all();
        $this->assertEqualsCanonicalizing(['Master album', 'UAE album'], $titles);
        $this->assertNotContains('Japan album', $titles);
    }

    // ── Banner (config key `app_slider`, admin screen "App Slider") ──────

    public function test_banners_endpoint_scopes_to_master_and_named_suborg(): void
    {
        Storage::fake('public');
        $this->installSuborgsModule();
        // app_slider is default_install=true (core) -- no explicit enable needed.
        [$uae, $jpn] = $this->seedUaeAndJapan();

        $slot = BannerSlot::query()->create([
            'code' => 'phaseb_test_slot',
            'name_en' => 'Phase B Test Slot',
            'max_items' => 10,
            'is_active' => true,
        ]);

        $master = Banner::factory()->published()->create(['sub_org_id' => null, 'title_en' => 'Master banner']);
        $uaeBanner = Banner::factory()->published()->create(['sub_org_id' => $uae->id, 'title_en' => 'UAE banner']);
        $jpnBanner = Banner::factory()->published()->create(['sub_org_id' => $jpn->id, 'title_en' => 'Japan banner']);

        foreach ([$master, $uaeBanner, $jpnBanner] as $i => $banner) {
            BannerSlotAssignment::query()->create([
                'banner_id' => $banner->id,
                'banner_slot_id' => $slot->id,
                'weight' => 100,
                'order_index' => $i * 10,
                'is_active' => true,
            ]);
        }

        $unscoped = $this->getJson('/api/v1/banners?slot=phaseb_test_slot');
        $unscoped->assertOk();
        $this->assertEqualsCanonicalizing(
            ['Master banner', 'UAE banner', 'Japan banner'],
            collect($unscoped->json('data.items'))->pluck('title')->all()
        );

        $scoped = $this->getJson('/api/v1/banners?slot=phaseb_test_slot', ['X-Sub-Org' => 'uae']);
        $scoped->assertOk();
        $titles = collect($scoped->json('data.items'))->pluck('title')->all();
        $this->assertEqualsCanonicalizing(['Master banner', 'UAE banner'], $titles);
        $this->assertNotContains('Japan banner', $titles);
    }

    // ── AnnouncementBanner ────────────────────────────────────────────

    public function test_announcements_endpoint_scopes_to_master_and_named_suborg(): void
    {
        $this->installSuborgsModule();
        $this->enableModule('announcement_banner');
        [$uae, $jpn] = $this->seedUaeAndJapan();

        AnnouncementBanner::factory()->live()->create(['sub_org_id' => null, 'title' => 'Master announcement']);
        AnnouncementBanner::factory()->live()->create(['sub_org_id' => $uae->id, 'title' => 'UAE announcement']);
        AnnouncementBanner::factory()->live()->create(['sub_org_id' => $jpn->id, 'title' => 'Japan announcement']);

        $unscoped = $this->getJson('/api/v1/announcements');
        $unscoped->assertOk();
        $this->assertEqualsCanonicalizing(
            ['Master announcement', 'UAE announcement', 'Japan announcement'],
            collect($unscoped->json('data.items'))->pluck('title')->all()
        );

        $scoped = $this->getJson('/api/v1/announcements', ['X-Sub-Org' => 'uae']);
        $scoped->assertOk();
        $titles = collect($scoped->json('data.items'))->pluck('title')->all();
        $this->assertEqualsCanonicalizing(['Master announcement', 'UAE announcement'], $titles);
        $this->assertNotContains('Japan announcement', $titles);
    }

    // ── AdBanner ──────────────────────────────────────────────────────

    public function test_ad_banners_endpoint_scopes_to_master_and_named_suborg(): void
    {
        Storage::fake('public');
        $this->installSuborgsModule();
        $this->enableModule('ad_banner');
        [$uae, $jpn] = $this->seedUaeAndJapan();

        $file = File::query()->create([
            'disk' => 'public',
            'path' => 'ad-banner/phaseb-test.jpg',
            'original_name' => 'phaseb-test.jpg',
            'mime_type' => 'image/jpeg',
            'size' => 1024,
            'scope' => 'public',
            'collection' => 'ad-banner',
        ]);

        $common = [
            'image_file_id' => $file->id,
            'redirect_url' => 'https://example.com',
            'is_active' => true,
            'target_pages' => [AdBanner::PAGE_HOME],
            'show_on_mobile' => true,
        ];

        AdBanner::query()->create($common + ['sub_org_id' => null, 'title' => 'Master ad banner']);
        AdBanner::query()->create($common + ['sub_org_id' => $uae->id, 'title' => 'UAE ad banner']);
        AdBanner::query()->create($common + ['sub_org_id' => $jpn->id, 'title' => 'Japan ad banner']);

        $unscoped = $this->getJson('/api/v1/ad-banners?page=home');
        $unscoped->assertOk();
        $this->assertEqualsCanonicalizing(
            ['Master ad banner', 'UAE ad banner', 'Japan ad banner'],
            collect($unscoped->json('data.items'))->pluck('title')->all()
        );

        $scoped = $this->getJson('/api/v1/ad-banners?page=home', ['X-Sub-Org' => 'uae']);
        $scoped->assertOk();
        $titles = collect($scoped->json('data.items'))->pluck('title')->all();
        $this->assertEqualsCanonicalizing(['Master ad banner', 'UAE ad banner'], $titles);
        $this->assertNotContains('Japan ad banner', $titles);
    }
}
