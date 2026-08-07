<?php

namespace Tests\Feature\SubOrgs;

use App\Models\PressRelease;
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
 * Task 15 (Sub-Orgs SP1 Phase B): the real `PressRelease` model, scoped via
 * BelongsToSubOrg + SharesContent (protected string $subOrgModule =
 * 'press_releases'), applying Task 14's proven Event template verbatim to
 * the second Phase B content model.
 */
class PressReleaseSubOrgScopingTest extends TestCase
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

    public function test_no_op_when_no_current_suborg_returns_all_rows(): void
    {
        $tenant = $this->createTestTenant();
        $tenant->update(['max_suborgs' => 5]);
        $tenant->run(function () {
            $this->freshPressReleases();
            $uae = SubOrg::create(['slug' => 'uae', 'name_en' => 'UAE', 'status' => 'active']);
            $jpn = SubOrg::create(['slug' => 'jpn', 'name_en' => 'Japan', 'status' => 'active']);

            PressRelease::factory()->create(['sub_org_id' => null, 'title_en' => 'Master press release']);
            PressRelease::factory()->create(['sub_org_id' => $uae->id, 'title_en' => 'UAE press release']);
            PressRelease::factory()->create(['sub_org_id' => $jpn->id, 'title_en' => 'Japan press release']);

            SubOrgContext::clear();

            // Genuine no-op: with no active suborg the global scope adds no
            // constraint at all, so every row (regardless of owner) returns.
            $this->assertEqualsCanonicalizing(
                ['Master press release', 'UAE press release', 'Japan press release'],
                PressRelease::pluck('title_en')->all()
            );
        });
    }

    public function test_legacy_master_row_backfilled_by_column_default_is_visible_to_suborg_viewer(): void
    {
        $tenant = $this->createTestTenant();
        $tenant->update(['max_suborgs' => 5]);
        $tenant->run(function () {
            $this->freshPressReleases();
            $uae = SubOrg::create(['slug' => 'uae', 'name_en' => 'UAE', 'status' => 'active']);
            $jpn = SubOrg::create(['slug' => 'jpn', 'name_en' => 'Japan', 'status' => 'active']);

            // Simulate a pre-migration row exactly as it looks the instant
            // this task's additive migration runs: sub_org_id stays NULL,
            // share_scope auto-backfills to 'master_all' via the column
            // default. Insert via the query builder (omitting all three new
            // columns) so both the ALTER TABLE default AND the absence of
            // the model's creating() hook are exercised the same way a
            // real legacy row would be.
            DB::table('press_releases')->insert([
                // title_en is now a read-only STORED generated column; a raw
                // query-builder insert must write the canonical `title` JSON base.
                'title' => json_encode(['en' => 'Legacy master press release']),
                'slug' => 'legacy-master-press-release',
                'publish_status' => 'draft',
                'is_featured' => false,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $raw = DB::table('press_releases')->where('slug', 'legacy-master-press-release')->first();
            $this->assertNull($raw->sub_org_id);
            $this->assertSame('master_all', $raw->share_scope);

            // A Japan-owned row so this assertion is non-vacuous: without
            // BelongsToSubOrg actually scoping the model, this row would
            // also show up to the UAE viewer below, failing the assertion.
            PressRelease::factory()->create(['sub_org_id' => $jpn->id, 'title_en' => 'Japan press release']);

            SubOrgContext::set($uae->fresh());

            // A legacy master row (share_scope defaulted, never touched by
            // the model) must still be treated as broadcast -- existing
            // content must not vanish for suborg viewers just because this
            // migration shipped -- while Japan's sibling row stays hidden.
            $this->assertEqualsCanonicalizing(['Legacy master press release'], PressRelease::pluck('title_en')->all());
        });
    }

    public function test_suborg_viewer_sees_master_and_own_but_not_sibling_leak(): void
    {
        $tenant = $this->createTestTenant();
        $tenant->update(['max_suborgs' => 5]);
        $tenant->run(function () {
            $this->freshPressReleases();
            $uae = SubOrg::create(['slug' => 'uae', 'name_en' => 'UAE', 'status' => 'active']);
            $jpn = SubOrg::create(['slug' => 'jpn', 'name_en' => 'Japan', 'status' => 'active']);

            PressRelease::factory()->create(['sub_org_id' => null, 'title_en' => 'Master press release']);
            PressRelease::factory()->create(['sub_org_id' => $uae->id, 'title_en' => 'UAE press release']);
            PressRelease::factory()->create(['sub_org_id' => $jpn->id, 'title_en' => 'Japan press release']);

            SubOrgContext::set($uae->fresh());

            $titles = PressRelease::pluck('title_en')->all();

            $this->assertEqualsCanonicalizing(['Master press release', 'UAE press release'], $titles);
            // Leak guard: Japan's press release must never surface to the
            // UAE viewer (press_releases' suborg_to_suborg default is
            // 'deny' per config/suborgs.php).
            $this->assertNotContains('Japan press release', $titles);
        });
    }
}
