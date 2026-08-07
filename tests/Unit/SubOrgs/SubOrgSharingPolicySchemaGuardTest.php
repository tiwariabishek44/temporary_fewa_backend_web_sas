<?php

namespace Tests\Unit\SubOrgs;

use App\Models\SubOrgSharingPolicy;
use Tests\TestCase;

/**
 * Fixture pointed at a table name that never exists on any connection this
 * suite touches -- lets us deterministically exercise SubOrgSharingPolicy::
 * mode()'s Schema::hasTable() guard without dropping the REAL
 * sub_org_sharing_policies table (which is shared, unmigrated-per-test,
 * physical schema -- see Tests\Concerns\RefreshTwoDatabases's one-time
 * migrate:fresh gate). `mode()` uses `static::query()` / `new static`
 * internally (late static binding), so calling it through this subclass
 * resolves against ITS $table, not the parent's.
 */
class SubOrgSharingPolicyMissingTableFixture extends SubOrgSharingPolicy
{
    protected $table = 'sub_org_sharing_policies_table_that_never_exists';
}

/**
 * Sub-Orgs SP1 Phase A (Task W, wrap item 1): regression test for the
 * Schema::hasTable() guard added to SubOrgSharingPolicy::mode(). Without the
 * guard, calling mode() against a connection where the tenant migrations
 * haven't run yet (e.g. a Unit test executing before any Feature/SubOrgs
 * test has triggered the one-time migrate:fresh -- see
 * .superpowers/sdd/progress.md, Task 4's carried IMPORTANT note) throws
 * "table missing" instead of falling back to config('suborgs.sharing_defaults').
 */
class SubOrgSharingPolicySchemaGuardTest extends TestCase
{
    public function test_mode_returns_config_default_when_table_is_absent(): void
    {
        $mode = SubOrgSharingPolicyMissingTableFixture::mode('news', 'suborg_to_suborg');

        $this->assertSame(
            config('suborgs.sharing_defaults.news.suborg_to_suborg'),
            $mode
        );
        $this->assertSame('deny', $mode);
    }

    public function test_mode_falls_back_to_deny_for_an_unknown_module_when_table_is_absent(): void
    {
        $mode = SubOrgSharingPolicyMissingTableFixture::mode('not_a_real_module', 'master_to_suborg');

        $this->assertSame('deny', $mode);
    }
}
