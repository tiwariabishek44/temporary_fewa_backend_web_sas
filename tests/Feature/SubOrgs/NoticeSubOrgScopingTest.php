<?php

namespace Tests\Feature\SubOrgs;

use App\Models\Notice;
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
 * Task 7 (Sub-Orgs SP1 Phase A): identical shape to Task 6's
 * NewsSubOrgScopingTest, for the real `Notice` model
 * (protected string $subOrgModule = 'notices').
 */
class NoticeSubOrgScopingTest extends TestCase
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
    private function freshNotices(): void
    {
        DB::table('sub_orgs')->delete();
        DB::table('sub_org_sharing_policies')->delete();
        Notice::withoutGlobalScopes()->delete();
    }

    public function test_no_op_when_no_current_suborg_returns_all_rows(): void
    {
        $tenant = $this->createTestTenant();
        $tenant->update(['max_suborgs' => 5]);
        $tenant->run(function () {
            $this->freshNotices();
            $uae = SubOrg::create(['slug' => 'uae', 'name_en' => 'UAE', 'status' => 'active']);
            $jpn = SubOrg::create(['slug' => 'jpn', 'name_en' => 'Japan', 'status' => 'active']);

            Notice::factory()->create(['sub_org_id' => null, 'title_en' => 'Master notice']);
            Notice::factory()->create(['sub_org_id' => $uae->id, 'title_en' => 'UAE notice']);
            Notice::factory()->create(['sub_org_id' => $jpn->id, 'title_en' => 'Japan notice']);

            SubOrgContext::clear();

            $this->assertEqualsCanonicalizing(
                ['Master notice', 'UAE notice', 'Japan notice'],
                Notice::pluck('title_en')->all()
            );
        });
    }

    public function test_legacy_master_row_backfilled_by_column_default_is_visible_to_suborg_viewer(): void
    {
        $tenant = $this->createTestTenant();
        $tenant->update(['max_suborgs' => 5]);
        $tenant->run(function () {
            $this->freshNotices();
            $uae = SubOrg::create(['slug' => 'uae', 'name_en' => 'UAE', 'status' => 'active']);
            $jpn = SubOrg::create(['slug' => 'jpn', 'name_en' => 'Japan', 'status' => 'active']);

            // Simulate a pre-migration row (see NewsSubOrgScopingTest for the
            // same rationale): omit sub_org_id/share_scope/share_targets so
            // MySQL's column defaults apply exactly as they would for a row
            // that existed before this task's migration ran.
            DB::table('notices')->insert([
                // title_en is now a read-only STORED generated column; a raw
                // query-builder insert must write the canonical `title` JSON base.
                'title' => json_encode(['en' => 'Legacy master notice']),
                'publish_status' => 'draft',
                'channel_mask' => 3,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $raw = DB::table('notices')->where('title_en', 'Legacy master notice')->first();
            $this->assertNull($raw->sub_org_id);
            $this->assertSame('master_all', $raw->share_scope);

            // A Japan-owned row so this assertion is non-vacuous -- see
            // NewsSubOrgScopingTest's equivalent test for the rationale.
            Notice::factory()->create(['sub_org_id' => $jpn->id, 'title_en' => 'Japan notice']);

            SubOrgContext::set($uae->fresh());

            $this->assertEqualsCanonicalizing(['Legacy master notice'], Notice::pluck('title_en')->all());
        });
    }

    public function test_suborg_viewer_sees_master_and_own_but_not_sibling_leak(): void
    {
        $tenant = $this->createTestTenant();
        $tenant->update(['max_suborgs' => 5]);
        $tenant->run(function () {
            $this->freshNotices();
            $uae = SubOrg::create(['slug' => 'uae', 'name_en' => 'UAE', 'status' => 'active']);
            $jpn = SubOrg::create(['slug' => 'jpn', 'name_en' => 'Japan', 'status' => 'active']);

            Notice::factory()->create(['sub_org_id' => null, 'title_en' => 'Master notice']);
            Notice::factory()->create(['sub_org_id' => $uae->id, 'title_en' => 'UAE notice']);
            Notice::factory()->create(['sub_org_id' => $jpn->id, 'title_en' => 'Japan notice']);

            SubOrgContext::set($uae->fresh());

            $titles = Notice::pluck('title_en')->all();

            $this->assertEqualsCanonicalizing(['Master notice', 'UAE notice'], $titles);
            $this->assertNotContains('Japan notice', $titles);
        });
    }
}
