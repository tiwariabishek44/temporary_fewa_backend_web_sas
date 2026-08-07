<?php

namespace Tests\Feature\SubOrgs;

use App\Models\AppSetting;
use App\Models\File;
use App\Models\MediaAlbum;
use App\Models\MediaItem;
use App\Models\SubOrg;
use App\Support\Settings\Settings;
use App\Support\SubOrgs\SubOrgContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event as EventFacade;
use Stancl\Tenancy\Events\TenantCreated;
use Stancl\Tenancy\Events\TenantDeleted;
use Stancl\Tenancy\Middleware\InitializeTenancyByDomainOrSubdomain;
use Stancl\Tenancy\Middleware\PreventAccessFromCentralDomains;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\Feature\Tenancy\CreatesTenant;
use Tests\TestCase;

/**
 * Task 17 (Sub-Orgs SP1 Phase B): the real `MediaAlbum` model, scoped via
 * BelongsToSubOrg + SharesContent (protected string $subOrgModule =
 * 'media_gallery'), applying Task 14's proven Event template to the fourth
 * Phase B content model. `MediaItem` deliberately gets NO own sub_org_id --
 * a suborg's photos are only reachable by loading their owning `MediaAlbum`
 * (already gated), matching `EventAttachment`'s treatment -- see
 * test_media_item_leak_guard_* below for the HTTP-level proof of that.
 */
class MediaAlbumSubOrgScopingTest extends TestCase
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

    public function test_no_op_when_no_current_suborg_returns_all_rows(): void
    {
        $tenant = $this->createTestTenant();
        $tenant->update(['max_suborgs' => 5]);
        $tenant->run(function () {
            $this->freshAlbums();
            $uae = SubOrg::create(['slug' => 'uae', 'name_en' => 'UAE', 'status' => 'active']);
            $jpn = SubOrg::create(['slug' => 'jpn', 'name_en' => 'Japan', 'status' => 'active']);

            MediaAlbum::factory()->create(['sub_org_id' => null, 'title_en' => 'Master album']);
            MediaAlbum::factory()->create(['sub_org_id' => $uae->id, 'title_en' => 'UAE album']);
            MediaAlbum::factory()->create(['sub_org_id' => $jpn->id, 'title_en' => 'Japan album']);

            SubOrgContext::clear();

            // Genuine no-op: with no active suborg the global scope adds no
            // constraint at all, so every row (regardless of owner) returns.
            $this->assertEqualsCanonicalizing(
                ['Master album', 'UAE album', 'Japan album'],
                MediaAlbum::pluck('title_en')->all()
            );
        });
    }

    public function test_legacy_master_row_backfilled_by_column_default_is_visible_to_suborg_viewer(): void
    {
        $tenant = $this->createTestTenant();
        $tenant->update(['max_suborgs' => 5]);
        $tenant->run(function () {
            $this->freshAlbums();
            $uae = SubOrg::create(['slug' => 'uae', 'name_en' => 'UAE', 'status' => 'active']);
            $jpn = SubOrg::create(['slug' => 'jpn', 'name_en' => 'Japan', 'status' => 'active']);

            // Simulate a pre-migration row exactly as it looks the instant
            // this task's additive migration runs: sub_org_id stays NULL,
            // share_scope auto-backfills to 'master_all' via the column
            // default. Insert via the query builder (omitting all three new
            // columns) so both the ALTER TABLE default AND the absence of
            // the model's creating() hook are exercised the same way a
            // real legacy row would be.
            DB::table('media_albums')->insert([
                // Layer B (dynamic i18n): `title_en` is now a STORED generated
                // column (read-only). Raw query-builder inserts must write the
                // canonical `title` JSON base, never the suffix column.
                'title' => json_encode(['en' => 'Legacy master album']),
                'publish_status' => 'draft',
                'is_featured' => false,
                'order_index' => 100,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $raw = DB::table('media_albums')->where('title_en', 'Legacy master album')->first();
            $this->assertNull($raw->sub_org_id);
            $this->assertSame('master_all', $raw->share_scope);

            // A Japan-owned row so this assertion is non-vacuous: without
            // BelongsToSubOrg actually scoping the model, this row would
            // also show up to the UAE viewer below, failing the assertion.
            MediaAlbum::factory()->create(['sub_org_id' => $jpn->id, 'title_en' => 'Japan album']);

            SubOrgContext::set($uae->fresh());

            // A legacy master row (share_scope defaulted, never touched by
            // the model) must still be treated as broadcast -- existing
            // content must not vanish for suborg viewers just because this
            // migration shipped -- while Japan's sibling row stays hidden.
            $this->assertEqualsCanonicalizing(['Legacy master album'], MediaAlbum::pluck('title_en')->all());
        });
    }

    public function test_suborg_viewer_sees_master_and_own_but_not_sibling_leak(): void
    {
        $tenant = $this->createTestTenant();
        $tenant->update(['max_suborgs' => 5]);
        $tenant->run(function () {
            $this->freshAlbums();
            $uae = SubOrg::create(['slug' => 'uae', 'name_en' => 'UAE', 'status' => 'active']);
            $jpn = SubOrg::create(['slug' => 'jpn', 'name_en' => 'Japan', 'status' => 'active']);

            MediaAlbum::factory()->create(['sub_org_id' => null, 'title_en' => 'Master album']);
            MediaAlbum::factory()->create(['sub_org_id' => $uae->id, 'title_en' => 'UAE album']);
            MediaAlbum::factory()->create(['sub_org_id' => $jpn->id, 'title_en' => 'Japan album']);

            SubOrgContext::set($uae->fresh());

            $titles = MediaAlbum::pluck('title_en')->all();

            $this->assertEqualsCanonicalizing(['Master album', 'UAE album'], $titles);
            // Leak guard: Japan's album must never surface to the UAE viewer
            // (media_gallery's suborg_to_suborg default is 'deny' per
            // config/suborgs.php).
            $this->assertNotContains('Japan album', $titles);
        });
    }

    /**
     * HTTP-level leak proof: `MediaItem` intentionally has no own
     * sub_org_id (see class docblock / MediaItem's docblock). The only
     * gate stopping a suborg viewer from reaching a sibling's photos is
     * that the ALBUM itself becomes unreachable once BelongsToSubOrg's
     * global scope excludes it from the real API route's implicit route
     * model binding. Proven at the HTTP layer (not the model layer)
     * because that's exactly the surface a missing MediaItem-level scope
     * would need to leak through -- mirrors ApiContentScopingTest's
     * stripped-tenancy-by-domain + X-Sub-Org header idiom (no
     * CreatesTenant/tenant->run needed: the default 'mysql' connection IS
     * the already-migrated tenant DB per phpunit.xml).
     */
    public function test_media_item_leak_guard_sibling_album_and_its_items_are_unreachable_via_api(): void
    {
        $this->withoutMiddleware([
            PreventAccessFromCentralDomains::class,
            InitializeTenancyByDomainOrSubdomain::class,
        ]);

        AppSetting::query()->updateOrCreate(['key' => 'modules.suborgs'], ['value_bool' => true]);
        Settings::flushCache();

        // A full getJson() request through the (stripped) tenant route
        // group reconnects the DB mid-request, which breaks
        // RefreshTwoDatabases's per-test transaction wrapping -- rows
        // written here COMMIT for real and would leak across other test
        // methods. Hard-delete at both ends, matching
        // ApiContentScopingTest's convention.
        DB::table('media_items')->delete();
        DB::table('media_albums')->delete();
        DB::table('sub_orgs')->delete();

        try {
            $uae = SubOrg::withoutEvents(fn () => SubOrg::create(['slug' => 'uae', 'name_en' => 'UAE', 'status' => 'active']));
            $jpn = SubOrg::withoutEvents(fn () => SubOrg::create(['slug' => 'jpn', 'name_en' => 'Japan', 'status' => 'active']));

            $japanAlbum = MediaAlbum::factory()->published()->create(['sub_org_id' => $jpn->id, 'title_en' => 'Japan Album']);
            $uaeAlbum = MediaAlbum::factory()->published()->create(['sub_org_id' => $uae->id, 'title_en' => 'UAE Album']);

            $file = File::factory()->create();
            MediaItem::factory()->create([
                'media_album_id' => $japanAlbum->id,
                'file_id' => $file->id,
                'title_en' => 'Secret Japan Photo',
                'is_active' => true,
            ]);

            // Sanity: the UAE viewer CAN reach their own album (proves the
            // module gate + route wiring work at all, so the 404 below is
            // actually the suborg scope, not an unrelated routing failure).
            $ownResponse = $this->getJson("/api/v1/media/albums/{$uaeAlbum->id}", ['X-Sub-Org' => 'uae']);
            $ownResponse->assertOk()->assertJsonFragment(['title' => 'UAE Album']);

            // The real leak scenario: a UAE viewer must never reach Japan's
            // album (nor its items) -- the album itself is scoped out by
            // BelongsToSubOrg's global scope during implicit route-model
            // binding, so Laravel's ModelNotFoundException surfaces as 404
            // before MediaGallery::albumDetail() (and thus MediaItem) is
            // ever touched.
            $response = $this->getJson("/api/v1/media/albums/{$japanAlbum->id}", ['X-Sub-Org' => 'uae']);

            $response->assertNotFound();
            $response->assertJsonMissing(['title' => 'Secret Japan Photo']);
        } finally {
            DB::table('media_items')->delete();
            DB::table('media_albums')->delete();
            DB::table('sub_orgs')->delete();
            Settings::flushCache();
        }
    }
}
