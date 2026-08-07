<?php

namespace Tests\Feature\SubOrgs;

use App\Models\SubOrg;
use App\Models\SubOrgSharingPolicy;
use App\Support\SubOrgs\BelongsToSubOrg;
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
 * Task 4 in-memory harness model — mirrors P0's `ScopedThing` (see
 * tests/Unit/SubOrgs/SubOrgScopeTest.php) but declares a real
 * `$subOrgModule` so its global scope goes through ContentSharingGate's
 * 'news' policy (M->S allow / S->S deny by default, per config/suborgs.php).
 */
class ScopedNewsThing extends Model
{
    use BelongsToSubOrg;

    protected $table = 'scoped_news_things';

    protected $guarded = [];

    public $timestamps = false;

    protected string $subOrgModule = 'news';
}

class SubOrgScopeGateTest extends TestCase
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
     * P0 workaround (Task 1 tenant-connection isolation fix was deferred —
     * see .superpowers/sdd/progress.md): tenant-DB writes inside
     * $tenant->run() are not transaction-wrapped by RefreshTwoDatabases, so
     * rows from a prior test method in this class can leak in. Clear first,
     * matching ContentSharingGateTest's convention.
     */
    private function freshScopedNewsThings(): void
    {
        DB::table('sub_orgs')->delete();
        DB::table('sub_org_sharing_policies')->delete();
        Schema::dropIfExists('scoped_news_things');
        Schema::create('scoped_news_things', function ($t) {
            $t->id();
            $t->unsignedBigInteger('sub_org_id')->nullable();
            $t->string('label');
        });
    }

    public function test_no_op_when_no_current_suborg(): void
    {
        $t = $this->createTestTenant();
        $t->update(['max_suborgs' => 5]);
        $t->run(function () {
            $this->freshScopedNewsThings();
            ScopedNewsThing::insert([
                ['sub_org_id' => null, 'label' => 'master'],
                ['sub_org_id' => 101, 'label' => 'uae'],
                ['sub_org_id' => 202, 'label' => 'jpn'],
            ]);

            SubOrgContext::clear();

            // Genuine no-op: the query carries NO sub_org_id constraint at all
            // (not merely a WHERE that happens to match everything) — the
            // zero-impact invariant a mutant flipping the early-return would break.
            $this->assertStringNotContainsString('sub_org_id', ScopedNewsThing::query()->toSql());
            $this->assertEqualsCanonicalizing(['master', 'uae', 'jpn'], ScopedNewsThing::pluck('label')->all());
        });
    }

    public function test_uae_viewer_sees_master_and_own_not_sibling_by_default(): void
    {
        $t = $this->createTestTenant();
        $t->update(['max_suborgs' => 5]);
        $t->run(function () {
            $this->freshScopedNewsThings();
            $uae = SubOrg::create(['slug' => 'uae', 'name_en' => 'UAE', 'status' => 'active']);
            $jpn = SubOrg::create(['slug' => 'jpn', 'name_en' => 'Japan', 'status' => 'active']);
            ScopedNewsThing::insert([
                ['sub_org_id' => null, 'label' => 'master'],
                ['sub_org_id' => $uae->id, 'label' => 'uae'],
                ['sub_org_id' => $jpn->id, 'label' => 'jpn'],
            ]);

            // news defaults: master_to_suborg=allow, suborg_to_suborg=deny
            SubOrgContext::set($uae->fresh());
            $this->assertEqualsCanonicalizing(['master', 'uae'], ScopedNewsThing::pluck('label')->all());
        });
    }

    public function test_sibling_included_when_suborg_to_suborg_allowed(): void
    {
        $t = $this->createTestTenant();
        $t->update(['max_suborgs' => 5]);
        $t->run(function () {
            $this->freshScopedNewsThings();
            $uae = SubOrg::create(['slug' => 'uae', 'name_en' => 'UAE', 'status' => 'active']);
            $jpn = SubOrg::create(['slug' => 'jpn', 'name_en' => 'Japan', 'status' => 'active']);
            ScopedNewsThing::insert([
                ['sub_org_id' => null, 'label' => 'master'],
                ['sub_org_id' => $uae->id, 'label' => 'uae'],
                ['sub_org_id' => $jpn->id, 'label' => 'jpn'],
            ]);
            SubOrgSharingPolicy::updateOrCreate(
                ['module_key' => 'news', 'direction' => 'suborg_to_suborg'],
                ['mode' => 'allow'],
            );

            SubOrgContext::set($uae->fresh());
            $this->assertEqualsCanonicalizing(['master', 'uae', 'jpn'], ScopedNewsThing::pluck('label')->all());
        });
    }

    public function test_master_rows_excluded_when_master_to_suborg_denied(): void
    {
        $t = $this->createTestTenant();
        $t->update(['max_suborgs' => 5]);
        $t->run(function () {
            $this->freshScopedNewsThings();
            $uae = SubOrg::create(['slug' => 'uae', 'name_en' => 'UAE', 'status' => 'active']);
            $jpn = SubOrg::create(['slug' => 'jpn', 'name_en' => 'Japan', 'status' => 'active']);
            ScopedNewsThing::insert([
                ['sub_org_id' => null, 'label' => 'master'],
                ['sub_org_id' => $uae->id, 'label' => 'uae'],
                ['sub_org_id' => $jpn->id, 'label' => 'jpn'],
            ]);
            SubOrgSharingPolicy::updateOrCreate(
                ['module_key' => 'news', 'direction' => 'master_to_suborg'],
                ['mode' => 'deny'],
            );

            SubOrgContext::set($uae->fresh());
            // Master excluded (M->S deny); jpn still excluded (S->S deny default) — only own.
            $this->assertEqualsCanonicalizing(['uae'], ScopedNewsThing::pluck('label')->all());
        });
    }
}
