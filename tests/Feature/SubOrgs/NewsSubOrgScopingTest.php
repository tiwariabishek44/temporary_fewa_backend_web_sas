<?php

namespace Tests\Feature\SubOrgs;

use App\Models\News;
use App\Models\SubOrg;
use App\Support\SubOrgs\SubOrgContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Stancl\Tenancy\Events\TenantCreated;
use Stancl\Tenancy\Events\TenantDeleted;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\Feature\Tenancy\CreatesTenant;
use Tests\TestCase;

/**
 * Task 6 (Sub-Orgs SP1 Phase A): the real `News` model, scoped via
 * BelongsToSubOrg + SharesContent (protected string $subOrgModule = 'news').
 * Mirrors the ScopedNewsThing/ScopedSharedThing synthetic-table harnesses
 * from Tasks 4/5 (tests/Feature/SubOrgs/SubOrgScopeGateTest.php,
 * ShareScopeTest.php) but exercises the actual production model + migration
 * end-to-end, including the zero-impact/legacy-row path required for
 * existing tenants that predate this task's migration.
 */
class NewsSubOrgScopingTest extends TestCase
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

    /**
     * Task 4/5's harness workaround still applies to real tenant tables:
     * tenant-DB writes inside $tenant->run() aren't wrapped by
     * RefreshTwoDatabases' transaction, so leftovers from a previous test
     * method in this class (or another SubOrgs test class run earlier in the
     * same process) can leak in. Clear first, matching the existing
     * convention in ContentSharingGateTest / ShareScopeTest.
     */
    private function freshNews(): void
    {
        DB::table('sub_orgs')->delete();
        DB::table('sub_org_sharing_policies')->delete();
        News::withoutGlobalScopes()->delete();
    }

    public function test_no_op_when_no_current_suborg_returns_all_rows(): void
    {
        $tenant = $this->createTestTenant();
        $tenant->update(['max_suborgs' => 5]);
        $tenant->run(function () {
            $this->freshNews();
            $uae = SubOrg::create(['slug' => 'uae', 'name_en' => 'UAE', 'status' => 'active']);
            $jpn = SubOrg::create(['slug' => 'jpn', 'name_en' => 'Japan', 'status' => 'active']);

            News::factory()->create(['sub_org_id' => null, 'title_en' => 'Master news']);
            News::factory()->create(['sub_org_id' => $uae->id, 'title_en' => 'UAE news']);
            News::factory()->create(['sub_org_id' => $jpn->id, 'title_en' => 'Japan news']);

            SubOrgContext::clear();

            // Genuine no-op: with no active suborg the global scope adds no
            // constraint at all, so every row (regardless of owner) returns.
            $this->assertEqualsCanonicalizing(
                ['Master news', 'UAE news', 'Japan news'],
                News::pluck('title_en')->all()
            );
        });
    }

    public function test_legacy_master_row_backfilled_by_column_default_is_visible_to_suborg_viewer(): void
    {
        $tenant = $this->createTestTenant();
        $tenant->update(['max_suborgs' => 5]);
        $tenant->run(function () {
            $this->freshNews();
            $uae = SubOrg::create(['slug' => 'uae', 'name_en' => 'UAE', 'status' => 'active']);
            $jpn = SubOrg::create(['slug' => 'jpn', 'name_en' => 'Japan', 'status' => 'active']);

            // Simulate a pre-migration row exactly as it looks the instant
            // this task's additive migration runs: sub_org_id is nullable
            // with no default (stays NULL), while share_scope is NOT NULL
            // DEFAULT 'master_all' -- MySQL auto-backfills every existing
            // row to 'master_all' when the column is added, with no manual
            // backfill script required. Insert via the query builder
            // (omitting all three new columns) so both the ALTER TABLE
            // default AND the absence of the model's creating() hook are
            // exercised the same way a real legacy row would be.
            // P3 hybrid i18n: `title_en` is now a STORED generated column
            // (read-only). A raw query-builder insert (which bypasses the
            // model's HasTranslatableJson interceptor) must write the canonical
            // `title` JSON column; `title_en` generates from it automatically.
            DB::table('news')->insert([
                'title' => json_encode(['en' => 'Legacy master news']),
                'slug' => 'legacy-master-news',
                'publish_status' => 'draft',
                'is_featured' => false,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $raw = DB::table('news')->where('slug', 'legacy-master-news')->first();
            $this->assertNull($raw->sub_org_id);
            $this->assertSame('master_all', $raw->share_scope);

            // A Japan-owned row so this assertion is non-vacuous: without
            // BelongsToSubOrg actually scoping the model, this row would
            // also show up to the UAE viewer below, failing the assertion.
            News::factory()->create(['sub_org_id' => $jpn->id, 'title_en' => 'Japan news']);

            SubOrgContext::set($uae->fresh());

            // A legacy master row (share_scope defaulted, never touched by
            // the model) must still be treated as broadcast -- existing
            // content must not vanish for suborg viewers just because this
            // migration shipped -- while Japan's sibling row stays hidden.
            $this->assertEqualsCanonicalizing(['Legacy master news'], News::pluck('title_en')->all());
        });
    }

    public function test_suborg_viewer_sees_master_and_own_but_not_sibling_leak(): void
    {
        $tenant = $this->createTestTenant();
        $tenant->update(['max_suborgs' => 5]);
        $tenant->run(function () {
            $this->freshNews();
            $uae = SubOrg::create(['slug' => 'uae', 'name_en' => 'UAE', 'status' => 'active']);
            $jpn = SubOrg::create(['slug' => 'jpn', 'name_en' => 'Japan', 'status' => 'active']);

            News::factory()->create(['sub_org_id' => null, 'title_en' => 'Master news']);
            News::factory()->create(['sub_org_id' => $uae->id, 'title_en' => 'UAE news']);
            News::factory()->create(['sub_org_id' => $jpn->id, 'title_en' => 'Japan news']);

            SubOrgContext::set($uae->fresh());

            $titles = News::pluck('title_en')->all();

            $this->assertEqualsCanonicalizing(['Master news', 'UAE news'], $titles);
            // Leak guard: Japan's news must never surface to the UAE viewer
            // (news' suborg_to_suborg default is 'deny' per config/suborgs.php).
            $this->assertNotContains('Japan news', $titles);
        });
    }
}
