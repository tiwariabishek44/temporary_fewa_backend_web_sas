<?php

namespace Tests\Feature\SubOrgs;

use App\Models\SubOrgSharingPolicy;
use Database\Seeders\SubOrgSharingPolicySeeder;
use Illuminate\Support\Facades\Event;
use Stancl\Tenancy\Events\TenantCreated;
use Stancl\Tenancy\Events\TenantDeleted;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\Feature\Tenancy\CreatesTenant;
use Tests\TestCase;

class SubOrgSharingPolicyTest extends TestCase
{
    use CreatesTenant, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Event::fake([TenantCreated::class, TenantDeleted::class]);
    }

    public function test_seeds_news_defaults_idempotently(): void
    {
        $this->createTestTenant()->run(function () {
            (new SubOrgSharingPolicySeeder)->run();
            (new SubOrgSharingPolicySeeder)->run();

            $this->assertSame('allow', SubOrgSharingPolicy::mode('news', 'master_to_suborg'));
            $this->assertSame('deny', SubOrgSharingPolicy::mode('news', 'suborg_to_suborg'));
            $this->assertSame('on_approval', SubOrgSharingPolicy::mode('news', 'suborg_to_master'));
            $this->assertSame(1, SubOrgSharingPolicy::where('module_key', 'news')->where('direction', 'master_to_suborg')->count());
        });
    }

    public function test_mode_falls_back_to_config_default_when_no_row(): void
    {
        $this->createTestTenant()->run(function () {
            $this->assertSame('deny', SubOrgSharingPolicy::mode('news', 'suborg_to_suborg'));
        });
    }
}
