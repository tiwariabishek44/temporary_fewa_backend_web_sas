<?php

namespace Tests\Feature\SubOrgs;

use App\Models\SubOrg;
use App\Models\SubOrgSharingPolicy;
use App\Support\SubOrgs\ContentSharingGate;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Stancl\Tenancy\Events\TenantCreated;
use Stancl\Tenancy\Events\TenantDeleted;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\Feature\Tenancy\CreatesTenant;
use Tests\TestCase;

class ContentSharingGateTest extends TestCase
{
    use CreatesTenant, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Event::fake([TenantCreated::class, TenantDeleted::class]);
    }

    public function test_no_viewer_means_no_scope(): void
    {
        $this->createTestTenant()->run(function () {
            $scope = app(ContentSharingGate::class)->visibleOwnerScope('news', null);
            $this->assertFalse($scope->applies);
        });
    }

    public function test_master_broadcast_and_own_but_not_sibling_by_default(): void
    {
        $t = $this->createTestTenant();
        $t->update(['max_suborgs' => 5]);
        $t->run(function () {
            // P0 workaround: tenant-DB writes inside $tenant->run() are not
            // transaction-wrapped by RefreshTwoDatabases, so rows from a
            // prior test method in this class can leak in. Clear first.
            DB::table('sub_orgs')->delete();
            DB::table('sub_org_sharing_policies')->delete();
            $uae = SubOrg::create(['slug' => 'uae', 'name_en' => 'UAE', 'status' => 'active']);
            SubOrg::create(['slug' => 'jpn', 'name_en' => 'Japan', 'status' => 'active']);
            // news defaults: M->S allow, S->S deny
            $scope = app(ContentSharingGate::class)->visibleOwnerScope('news', $uae->fresh());
            $this->assertTrue($scope->applies);
            $this->assertTrue($scope->includeMaster);          // M->S allow
            $this->assertcontains($uae->id, $scope->ownerIds); // own
            $this->assertCount(1, $scope->ownerIds);           // no siblings (S->S deny)
        });
    }

    public function test_sibling_visible_when_suborg_to_suborg_allowed(): void
    {
        $t = $this->createTestTenant();
        $t->update(['max_suborgs' => 5]);
        $t->run(function () {
            DB::table('sub_orgs')->delete();
            DB::table('sub_org_sharing_policies')->delete();
            $uae = SubOrg::create(['slug' => 'uae', 'name_en' => 'UAE', 'status' => 'active']);
            $jpn = SubOrg::create(['slug' => 'jpn', 'name_en' => 'Japan', 'status' => 'active']);
            SubOrgSharingPolicy::updateOrCreate(['module_key' => 'news', 'direction' => 'suborg_to_suborg'], ['mode' => 'allow']);
            $scope = app(ContentSharingGate::class)->visibleOwnerScope('news', $uae->fresh());
            $this->assertEqualsCanonicalizing([$uae->id, $jpn->id], $scope->ownerIds);
        });
    }

    public function test_master_broadcast_hidden_when_denied(): void
    {
        $t = $this->createTestTenant();
        $t->update(['max_suborgs' => 5]);
        $t->run(function () {
            DB::table('sub_orgs')->delete();
            DB::table('sub_org_sharing_policies')->delete();
            $uae = SubOrg::create(['slug' => 'uae', 'name_en' => 'UAE', 'status' => 'active']);
            SubOrgSharingPolicy::updateOrCreate(['module_key' => 'news', 'direction' => 'master_to_suborg'], ['mode' => 'deny']);
            $scope = app(ContentSharingGate::class)->visibleOwnerScope('news', $uae->fresh());
            $this->assertFalse($scope->includeMaster);
        });
    }

    /**
     * Task 5: carried Task 3/4 minor -- a suspended sibling's ownerId must
     * never be included, even when the module's S->S policy is allow.
     */
    public function test_suspended_sibling_excluded_even_when_suborg_to_suborg_allowed(): void
    {
        $t = $this->createTestTenant();
        $t->update(['max_suborgs' => 5]);
        $t->run(function () {
            DB::table('sub_orgs')->delete();
            DB::table('sub_org_sharing_policies')->delete();
            $uae = SubOrg::create(['slug' => 'uae', 'name_en' => 'UAE', 'status' => 'active']);
            $jpn = SubOrg::create(['slug' => 'jpn', 'name_en' => 'Japan', 'status' => 'suspended']);
            SubOrgSharingPolicy::updateOrCreate(['module_key' => 'news', 'direction' => 'suborg_to_suborg'], ['mode' => 'allow']);
            $scope = app(ContentSharingGate::class)->visibleOwnerScope('news', $uae->fresh());
            $this->assertEqualsCanonicalizing([$uae->id], $scope->ownerIds);
            $this->assertNotContains($jpn->id, $scope->ownerIds);
        });
    }
}
