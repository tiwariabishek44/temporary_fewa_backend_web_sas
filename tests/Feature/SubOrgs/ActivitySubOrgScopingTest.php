<?php

namespace Tests\Feature\SubOrgs;

use App\Models\Activity;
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
 * Task 16 (Sub-Orgs SP1 Phase B): the real `Activity` model, scoped via
 * BelongsToSubOrg + SharesContent (protected string $subOrgModule =
 * 'activities'), applying Phase B's proven Event/PressRelease template
 * (EventSubOrgScopingTest / PressReleaseSubOrgScopingTest) to the "Our
 * Works" module.
 */
class ActivitySubOrgScopingTest extends TestCase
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
    private function freshActivities(): void
    {
        DB::table('sub_orgs')->delete();
        DB::table('sub_org_sharing_policies')->delete();
        Activity::withoutGlobalScopes()->delete();
    }

    public function test_no_op_when_no_current_suborg_returns_all_rows(): void
    {
        $tenant = $this->createTestTenant();
        $tenant->update(['max_suborgs' => 5]);
        $tenant->run(function () {
            $this->freshActivities();
            $uae = SubOrg::create(['slug' => 'uae', 'name_en' => 'UAE', 'status' => 'active']);
            $jpn = SubOrg::create(['slug' => 'jpn', 'name_en' => 'Japan', 'status' => 'active']);

            Activity::factory()->create(['sub_org_id' => null, 'title_en' => 'Master activity']);
            Activity::factory()->create(['sub_org_id' => $uae->id, 'title_en' => 'UAE activity']);
            Activity::factory()->create(['sub_org_id' => $jpn->id, 'title_en' => 'Japan activity']);

            SubOrgContext::clear();

            // Genuine no-op: with no active suborg the global scope adds no
            // constraint at all, so every row (regardless of owner) returns.
            $this->assertEqualsCanonicalizing(
                ['Master activity', 'UAE activity', 'Japan activity'],
                Activity::pluck('title_en')->all()
            );
        });
    }

    public function test_legacy_master_row_backfilled_by_column_default_is_visible_to_suborg_viewer(): void
    {
        $tenant = $this->createTestTenant();
        $tenant->update(['max_suborgs' => 5]);
        $tenant->run(function () {
            $this->freshActivities();
            $uae = SubOrg::create(['slug' => 'uae', 'name_en' => 'UAE', 'status' => 'active']);
            $jpn = SubOrg::create(['slug' => 'jpn', 'name_en' => 'Japan', 'status' => 'active']);

            // Simulate a pre-migration row exactly as it looks the instant
            // this task's additive migration runs: sub_org_id stays NULL,
            // share_scope auto-backfills to 'master_all' via the column
            // default. Insert via the query builder (omitting all three new
            // columns plus the model-managed defaults) so both the ALTER
            // TABLE default AND the absence of the model's creating() hook
            // are exercised the same way a real legacy row would be. Only
            // title_en + slug are NOT NULL without a column default on this
            // table (see 2026_06_19_100200_create_activities_table.php).
            // Hybrid JSON i18n: `title_en` is now a STORED generated column
            // (read-only). Write the canonical `title` JSON base so this raw
            // legacy-row insert exercises the DB defaults without hitting the
            // read-only generated column.
            DB::table('activities')->insert([
                'title' => json_encode(['en' => 'Legacy master activity']),
                'slug' => 'legacy-master-activity',
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $raw = DB::table('activities')->where('slug', 'legacy-master-activity')->first();
            $this->assertNull($raw->sub_org_id);
            $this->assertSame('master_all', $raw->share_scope);

            // A Japan-owned row so this assertion is non-vacuous: without
            // BelongsToSubOrg actually scoping the model, this row would
            // also show up to the UAE viewer below, failing the assertion.
            Activity::factory()->create(['sub_org_id' => $jpn->id, 'title_en' => 'Japan activity']);

            SubOrgContext::set($uae->fresh());

            // A legacy master row (share_scope defaulted, never touched by
            // the model) must still be treated as broadcast -- existing
            // content must not vanish for suborg viewers just because this
            // migration shipped -- while Japan's sibling row stays hidden.
            $this->assertEqualsCanonicalizing(['Legacy master activity'], Activity::pluck('title_en')->all());
        });
    }

    public function test_suborg_viewer_sees_master_and_own_but_not_sibling_leak(): void
    {
        $tenant = $this->createTestTenant();
        $tenant->update(['max_suborgs' => 5]);
        $tenant->run(function () {
            $this->freshActivities();
            $uae = SubOrg::create(['slug' => 'uae', 'name_en' => 'UAE', 'status' => 'active']);
            $jpn = SubOrg::create(['slug' => 'jpn', 'name_en' => 'Japan', 'status' => 'active']);

            Activity::factory()->create(['sub_org_id' => null, 'title_en' => 'Master activity']);
            Activity::factory()->create(['sub_org_id' => $uae->id, 'title_en' => 'UAE activity']);
            Activity::factory()->create(['sub_org_id' => $jpn->id, 'title_en' => 'Japan activity']);

            SubOrgContext::set($uae->fresh());

            $titles = Activity::pluck('title_en')->all();

            $this->assertEqualsCanonicalizing(['Master activity', 'UAE activity'], $titles);
            // Leak guard: Japan's activity must never surface to the UAE viewer
            // (activities' suborg_to_suborg default is 'deny' per config/suborgs.php).
            $this->assertNotContains('Japan activity', $titles);
        });
    }

    /**
     * Task 16's assigned "verify first" step: PublicActivitiesController
     * queries Activity::query() directly (no TenantCache::remember(), no
     * dedicated PublicSite service class) -- confirmed by reading the
     * controller source. This means the global scope alone is sufficient
     * for the public read path; there is no cache-bleed bug to fix here
     * (unlike EventBoard/PressRoom in Tasks 14-15). This test proves the
     * public controller's query is gate-scoped end-to-end via the real
     * Eloquent model (no cache layer in the way that could serve a stale,
     * wrong-scope result).
     */
    public function test_public_activities_query_is_gate_scoped_with_no_caching_layer_involved(): void
    {
        $tenant = $this->createTestTenant();
        $tenant->update(['max_suborgs' => 5]);
        $tenant->run(function () {
            $this->freshActivities();
            $uae = SubOrg::create(['slug' => 'uae', 'name_en' => 'UAE', 'status' => 'active']);
            $jpn = SubOrg::create(['slug' => 'jpn', 'name_en' => 'Japan', 'status' => 'active']);

            Activity::factory()->published()->create(['sub_org_id' => null, 'title_en' => 'Master activity']);
            Activity::factory()->published()->create(['sub_org_id' => $uae->id, 'title_en' => 'UAE activity']);
            Activity::factory()->published()->create(['sub_org_id' => $jpn->id, 'title_en' => 'Japan activity']);

            SubOrgContext::clear();
            $this->assertEqualsCanonicalizing(
                ['Master activity', 'UAE activity', 'Japan activity'],
                Activity::published()->pluck('title_en')->all()
            );

            SubOrgContext::set($uae->fresh());
            $titles = Activity::published()->pluck('title_en')->all();
            $this->assertEqualsCanonicalizing(['Master activity', 'UAE activity'], $titles);
            $this->assertNotContains('Japan activity', $titles);
        });
    }
}
