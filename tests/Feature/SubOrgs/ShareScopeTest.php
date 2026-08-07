<?php

namespace Tests\Feature\SubOrgs;

use App\Models\SubOrg;
use App\Models\SubOrgSharingPolicy;
use App\Support\SubOrgs\BelongsToSubOrg;
use App\Support\SubOrgs\SharesContent;
use App\Support\SubOrgs\SubOrgContext;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;
use Stancl\Tenancy\Events\TenantCreated;
use Stancl\Tenancy\Events\TenantDeleted;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\Feature\Tenancy\CreatesTenant;
use Tests\TestCase;

/**
 * Task 5 (Sub-Orgs SP1 Phase A) harness -- mirrors Task 4's ScopedNewsThing
 * (tests/Feature/SubOrgs/SubOrgScopeGateTest.php) but also `use`s
 * SharesContent, so both the owner-level (module policy) filter AND the
 * per-item share_scope narrowing are exercised together end-to-end through
 * the real SubOrgScope global scope.
 */
class ScopedSharedThing extends Model
{
    use BelongsToSubOrg;
    use SharesContent;

    protected $table = 'scoped_shared_things';

    protected $guarded = [];

    public $timestamps = false;

    protected string $subOrgModule = 'news';
}

class ShareScopeTest extends TestCase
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
     * P0/Task-4 workaround (Task 1's tenant-connection transaction wrap was
     * deliberately deferred): tenant-DB writes inside $tenant->run() are not
     * rolled back between test methods, so clear first (matches the
     * convention in ContentSharingGateTest / SubOrgScopeGateTest).
     */
    private function freshScopedSharedThings(): void
    {
        DB::table('sub_orgs')->delete();
        DB::table('sub_org_sharing_policies')->delete();
        Schema::dropIfExists('scoped_shared_things');
        Schema::create('scoped_shared_things', function ($t) {
            $t->id();
            $t->unsignedBigInteger('sub_org_id')->nullable();
            $t->string('share_scope')->nullable();
            $t->json('share_targets')->nullable();
            $t->string('label');
        });
    }

    public function test_no_op_when_no_current_suborg(): void
    {
        $t = $this->createTestTenant();
        $t->update(['max_suborgs' => 5]);
        $t->run(function () {
            $this->freshScopedSharedThings();
            ScopedSharedThing::insert([
                ['sub_org_id' => null, 'share_scope' => 'master_only', 'share_targets' => null, 'label' => 'internal'],
                ['sub_org_id' => 101, 'share_scope' => 'suborg_private', 'share_targets' => null, 'label' => 'private'],
            ]);

            SubOrgContext::clear();

            // Genuine no-op: no sub_org_id/share_scope predicate at all.
            $sql = ScopedSharedThing::query()->toSql();
            $this->assertStringNotContainsString('sub_org_id', $sql);
            $this->assertStringNotContainsString('share_scope', $sql);
            $this->assertEqualsCanonicalizing(['internal', 'private'], ScopedSharedThing::pluck('label')->all());
        });
    }

    public function test_master_only_hidden_from_suborg_even_when_master_to_suborg_allowed(): void
    {
        $t = $this->createTestTenant();
        $t->update(['max_suborgs' => 5]);
        $t->run(function () {
            $this->freshScopedSharedThings();
            $uae = SubOrg::create(['slug' => 'uae', 'name_en' => 'UAE', 'status' => 'active']);
            // news defaults: master_to_suborg = allow
            ScopedSharedThing::insert([
                ['sub_org_id' => null, 'share_scope' => 'master_all', 'share_targets' => null, 'label' => 'broadcast'],
                ['sub_org_id' => null, 'share_scope' => 'master_only', 'share_targets' => null, 'label' => 'internal'],
            ]);

            SubOrgContext::set($uae->fresh());
            $this->assertEqualsCanonicalizing(['broadcast'], ScopedSharedThing::pluck('label')->all());
        });
    }

    public function test_master_selected_visible_only_to_listed_suborgs(): void
    {
        $t = $this->createTestTenant();
        $t->update(['max_suborgs' => 5]);
        $t->run(function () {
            $this->freshScopedSharedThings();
            $uae = SubOrg::create(['slug' => 'uae', 'name_en' => 'UAE', 'status' => 'active']);
            $jpn = SubOrg::create(['slug' => 'jpn', 'name_en' => 'Japan', 'status' => 'active']);
            ScopedSharedThing::insert([
                ['sub_org_id' => null, 'share_scope' => 'master_selected', 'share_targets' => json_encode([$uae->id]), 'label' => 'uae-only'],
            ]);

            SubOrgContext::set($uae->fresh());
            $this->assertEqualsCanonicalizing(['uae-only'], ScopedSharedThing::pluck('label')->all());

            SubOrgContext::set($jpn->fresh());
            $this->assertSame([], ScopedSharedThing::pluck('label')->all());
        });
    }

    public function test_suborg_private_hidden_from_siblings_even_when_suborg_to_suborg_allowed(): void
    {
        $t = $this->createTestTenant();
        $t->update(['max_suborgs' => 5]);
        $t->run(function () {
            $this->freshScopedSharedThings();
            $uae = SubOrg::create(['slug' => 'uae', 'name_en' => 'UAE', 'status' => 'active']);
            $jpn = SubOrg::create(['slug' => 'jpn', 'name_en' => 'Japan', 'status' => 'active']);
            SubOrgSharingPolicy::updateOrCreate(['module_key' => 'news', 'direction' => 'suborg_to_suborg'], ['mode' => 'allow']);
            ScopedSharedThing::insert([
                ['sub_org_id' => $jpn->id, 'share_scope' => 'suborg_private', 'share_targets' => null, 'label' => 'jpn-private'],
            ]);

            SubOrgContext::set($uae->fresh());
            $this->assertSame([], ScopedSharedThing::pluck('label')->all());

            // jpn always sees its own private item.
            SubOrgContext::set($jpn->fresh());
            $this->assertEqualsCanonicalizing(['jpn-private'], ScopedSharedThing::pluck('label')->all());
        });
    }

    public function test_suborg_shared_visible_to_listed_siblings_when_suborg_to_suborg_allowed(): void
    {
        $t = $this->createTestTenant();
        $t->update(['max_suborgs' => 5]);
        $t->run(function () {
            $this->freshScopedSharedThings();
            $uae = SubOrg::create(['slug' => 'uae', 'name_en' => 'UAE', 'status' => 'active']);
            $jpn = SubOrg::create(['slug' => 'jpn', 'name_en' => 'Japan', 'status' => 'active']);
            $ind = SubOrg::create(['slug' => 'ind', 'name_en' => 'India', 'status' => 'active']);
            SubOrgSharingPolicy::updateOrCreate(['module_key' => 'news', 'direction' => 'suborg_to_suborg'], ['mode' => 'allow']);
            ScopedSharedThing::insert([
                ['sub_org_id' => $jpn->id, 'share_scope' => 'suborg_shared', 'share_targets' => json_encode([$uae->id]), 'label' => 'jpn-shared-to-uae'],
            ]);

            SubOrgContext::set($uae->fresh());
            $this->assertEqualsCanonicalizing(['jpn-shared-to-uae'], ScopedSharedThing::pluck('label')->all());

            // ind is a sibling too, but not a listed target -- must not see it.
            SubOrgContext::set($ind->fresh());
            $this->assertSame([], ScopedSharedThing::pluck('label')->all());
        });
    }

    public function test_suspended_sibling_owner_excluded_even_when_shared_and_suborg_to_suborg_allowed(): void
    {
        $t = $this->createTestTenant();
        $t->update(['max_suborgs' => 5]);
        $t->run(function () {
            $this->freshScopedSharedThings();
            $uae = SubOrg::create(['slug' => 'uae', 'name_en' => 'UAE', 'status' => 'active']);
            $jpn = SubOrg::create(['slug' => 'jpn', 'name_en' => 'Japan', 'status' => 'suspended']);
            SubOrgSharingPolicy::updateOrCreate(['module_key' => 'news', 'direction' => 'suborg_to_suborg'], ['mode' => 'allow']);
            ScopedSharedThing::insert([
                ['sub_org_id' => $jpn->id, 'share_scope' => 'suborg_shared', 'share_targets' => json_encode([$uae->id]), 'label' => 'jpn-shared-to-uae'],
            ]);

            SubOrgContext::set($uae->fresh());
            // jpn is suspended: its content must not surface to any sibling,
            // even though it was explicitly shared to uae and S->S is allowed.
            $this->assertSame([], ScopedSharedThing::pluck('label')->all());
        });
    }

    public function test_stamps_share_scope_default_based_on_current_sub_org(): void
    {
        $t = $this->createTestTenant();
        $t->update(['max_suborgs' => 5]);
        $t->run(function () {
            $this->freshScopedSharedThings();
            $uae = SubOrg::create(['slug' => 'uae', 'name_en' => 'UAE', 'status' => 'active']);

            SubOrgContext::clear();
            $master = ScopedSharedThing::create(['label' => 'from-master']);
            $this->assertSame('master_all', $master->share_scope);

            SubOrgContext::set($uae->fresh());
            $suborg = ScopedSharedThing::create(['label' => 'from-uae']);
            $this->assertSame('suborg_private', $suborg->share_scope);
        });
    }
}
