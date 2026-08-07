<?php

namespace Tests\Unit\SubOrgs;

use App\Models\SubOrg;
use App\Support\SubOrgs\BelongsToSubOrg;
use App\Support\SubOrgs\SubOrgContext;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class ScopedThing extends Model
{
    use BelongsToSubOrg;

    protected $table = 'scoped_things';

    protected $guarded = [];

    public $timestamps = false;

    // Task 4 (SP1 Phase A) requires BelongsToSubOrg consumers to declare a
    // module key so SubOrgScope can resolve the ContentSharingGate policy.
    // 'news' reproduces this fixture's original own+master expectations
    // (news defaults: master_to_suborg=allow, suborg_to_suborg=deny).
    protected string $subOrgModule = 'news';
}

class SubOrgScopeTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Task 4 (SP1 Phase A): SubOrgScope now delegates to the DB-backed
        // ContentSharingGate (reads sub_org_sharing_policies). This Unit
        // test has no RefreshDatabase/tenant bootstrapping of its own and
        // shares the physical test DB with the Feature suite, whose tenant
        // writes are not transaction-wrapped (see .superpowers/sdd/progress.md
        // — Task 1 was deferred), so a 'news' policy row from another test
        // file can persist and leak in. Clear any such stale row so the
        // 'news' module falls back to its config defaults (master_to_suborg
        // =allow, suborg_to_suborg=deny) that this fixture's expectations
        // rely on. No-op (skipped) if the table doesn't exist yet, e.g. when
        // this suite runs before any Feature/SubOrgs test has migrated it.
        if (Schema::hasTable('sub_org_sharing_policies')) {
            DB::table('sub_org_sharing_policies')->where('module_key', 'news')->delete();
        }

        Schema::create('scoped_things', function ($t) {
            $t->id();
            $t->unsignedBigInteger('sub_org_id')->nullable();
            $t->string('label');
        });
        ScopedThing::insert([
            ['sub_org_id' => null, 'label' => 'master'],
            ['sub_org_id' => 1, 'label' => 'ktm'],
            ['sub_org_id' => 2, 'label' => 'pkr'],
        ]);
    }

    protected function tearDown(): void
    {
        SubOrgContext::clear();
        Schema::dropIfExists('scoped_things');
        parent::tearDown();
    }

    public function test_no_op_when_no_current_suborg(): void
    {
        SubOrgContext::clear();
        $this->assertSame(3, ScopedThing::count()); // ALL rows — identical to unscoped
    }

    public function test_scopes_to_own_plus_master_when_active(): void
    {
        $s = new SubOrg(['slug' => 'ktm']);
        $s->id = 1;
        SubOrgContext::set($s);
        // sees master (null) + own (1), not pkr (2)
        $this->assertEqualsCanonicalizing(['master', 'ktm'], ScopedThing::pluck('label')->all());
    }

    public function test_stamps_sub_org_id_on_create(): void
    {
        $s = new SubOrg(['slug' => 'ktm']);
        $s->id = 1;
        SubOrgContext::set($s);
        $row = ScopedThing::create(['label' => 'new']);
        $this->assertSame(1, (int) $row->sub_org_id);
    }
}
