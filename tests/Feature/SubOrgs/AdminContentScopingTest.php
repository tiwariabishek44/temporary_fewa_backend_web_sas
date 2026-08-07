<?php

namespace Tests\Feature\SubOrgs;

use App\Events\NoticePublished;
use App\Livewire\Admin\Cms\NewsTable;
use App\Livewire\Admin\Cms\NoticeDeliveryReport;
use App\Livewire\Admin\Cms\NoticeTable;
use App\Models\AdminUser;
use App\Models\News;
use App\Models\Notice;
use App\Models\Permission;
use App\Models\SubOrg;
use App\Services\Admin\AdminDashboardService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Stancl\Tenancy\Events\TenantCreated;
use Stancl\Tenancy\Events\TenantDeleted;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\Feature\Tenancy\CreatesTenant;
use Tests\TestCase;

/**
 * Task W (Sub-Orgs SP1 Phase A wrap): closes the cross-suborg admin-access
 * gap the audit found. SubOrgScope (via BelongsToSubOrg on News/Notice) keys
 * visibility off current_sub_org() -- the REQUEST HOST's suborg -- NOT the
 * acting admin's own admin_users.sub_org_id. Every screen exercised here is
 * served on the master host, so without an explicit guard a suborg-scoped
 * admin granted cms.news.manage/cms.notices.manage would see/edit EVERY
 * suborg's + master's content through these full-management admin screens,
 * and every suborg's notices in the shared dashboard's "recent notices"
 * widget.
 *
 * AdminUser::isMasterAdmin() returns true whenever admin_users.sub_org_id IS
 * NULL -- true for every admin that exists in production today -- so gating
 * on it is zero-impact for the entire current admin base and only blocks a
 * FUTURE suborg-scoped admin (none can be created via product UI yet).
 *
 * Mirrors ContentApprovalQueueTest's idioms (CreatesTenant +
 * RefreshTwoDatabases, $tenant->run(), per-test DB cleanup) and
 * MenuBuilderTest's `test_admin_without_permission_gets_403` pattern (direct
 * component instantiation + HttpException catch), since NewsTable /
 * NoticeTable / NoticeDeliveryReport are nested tab components, not routed
 * directly, so Livewire::test() can't be reached via an HTTP smoke test.
 */
class AdminContentScopingTest extends TestCase
{
    use CreatesTenant, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Event::fake([TenantCreated::class, TenantDeleted::class]);
    }

    /**
     * Task 6+7's leak-prevention idiom: tenant-DB writes inside
     * $tenant->run() aren't wrapped by RefreshTwoDatabases' transaction, so
     * leftovers from a previous test method (or another SubOrgs test class
     * run earlier in the same process) can leak in.
     */
    private function freshState(): void
    {
        DB::table('sub_orgs')->delete();
        DB::table('sub_org_sharing_policies')->delete();
        News::withoutGlobalScopes()->delete();
        Notice::withoutGlobalScopes()->delete();
    }

    private function grantPermission(AdminUser $admin, string $name): void
    {
        $permission = Permission::query()->firstOrCreate(
            ['name' => $name],
            ['display_name' => ucfirst(str_replace('.', ' ', $name)), 'group' => 'cms'],
        );

        $admin->permissions()->syncWithoutDetaching([$permission->id]);
    }

    private function makeBranch(): SubOrg
    {
        return SubOrg::withoutEvents(fn () => SubOrg::create(['slug' => 'branch', 'name_en' => 'Branch', 'status' => 'active']));
    }

    // -----------------------------------------------------------------
    // 1. NewsTable (list + publish/archive/markDraft/toggleFeatured)
    // -----------------------------------------------------------------

    public function test_master_admin_can_mount_news_table(): void
    {
        $tenant = $this->createTestTenant();
        $tenant->run(function (): void {
            $this->freshState();

            $admin = AdminUser::factory()->create(['sub_org_id' => null]);
            $this->grantPermission($admin, 'cms.news.manage');
            $this->actingAs($admin, 'admin');

            $component = new NewsTable;
            $component->mount();

            // No HttpException thrown => the guard is a no-op for a master admin.
            $this->addToAssertionCount(1);
        });
    }

    public function test_suborg_scoped_admin_cannot_mount_news_table(): void
    {
        $tenant = $this->createTestTenant();
        $tenant->run(function (): void {
            $this->freshState();

            $branch = $this->makeBranch();
            $admin = AdminUser::factory()->create(['sub_org_id' => $branch->id]);
            $this->grantPermission($admin, 'cms.news.manage');
            $this->actingAs($admin, 'admin');

            $component = new NewsTable;

            try {
                $component->mount();
                $this->fail('Expected mount() to abort with 403 for a suborg-scoped admin.');
            } catch (HttpException $e) {
                $this->assertSame(403, $e->getStatusCode());
            }
        });
    }

    public function test_suborg_scoped_admin_cannot_archive_news_directly(): void
    {
        $tenant = $this->createTestTenant();
        $tenant->run(function (): void {
            $this->freshState();

            $branch = $this->makeBranch();
            $news = News::factory()->create(['sub_org_id' => null, 'title_en' => 'Zonal update']);

            $admin = AdminUser::factory()->create(['sub_org_id' => $branch->id]);
            $this->grantPermission($admin, 'cms.news.manage');
            $this->actingAs($admin, 'admin');

            $component = new NewsTable;

            try {
                $component->archive($news->id);
                $this->fail('Expected archive() to abort with 403 for a suborg-scoped admin.');
            } catch (HttpException $e) {
                $this->assertSame(403, $e->getStatusCode());
            }

            $this->assertSame('draft', News::withoutGlobalScopes()->findOrFail($news->id)->publish_status);
        });
    }

    // -----------------------------------------------------------------
    // 2. NoticeTable (list + publish/archive/markDraft)
    // -----------------------------------------------------------------

    public function test_master_admin_can_mount_notice_table(): void
    {
        $tenant = $this->createTestTenant();
        $tenant->run(function (): void {
            $this->freshState();

            $admin = AdminUser::factory()->create(['sub_org_id' => null]);
            $this->grantPermission($admin, 'cms.notices.manage');
            $this->actingAs($admin, 'admin');

            $component = new NoticeTable;
            $component->mount();

            $this->addToAssertionCount(1);
        });
    }

    public function test_suborg_scoped_admin_cannot_mount_notice_table(): void
    {
        $tenant = $this->createTestTenant();
        $tenant->run(function (): void {
            $this->freshState();

            $branch = $this->makeBranch();
            $admin = AdminUser::factory()->create(['sub_org_id' => $branch->id]);
            $this->grantPermission($admin, 'cms.notices.manage');
            $this->actingAs($admin, 'admin');

            $component = new NoticeTable;

            try {
                $component->mount();
                $this->fail('Expected mount() to abort with 403 for a suborg-scoped admin.');
            } catch (HttpException $e) {
                $this->assertSame(403, $e->getStatusCode());
            }
        });
    }

    public function test_suborg_scoped_admin_cannot_archive_notice_directly(): void
    {
        $tenant = $this->createTestTenant();
        $tenant->run(function (): void {
            $this->freshState();

            $branch = $this->makeBranch();
            $notice = Notice::factory()->create(['sub_org_id' => null, 'title_en' => 'Zonal notice']);

            $admin = AdminUser::factory()->create(['sub_org_id' => $branch->id]);
            $this->grantPermission($admin, 'cms.notices.manage');
            $this->actingAs($admin, 'admin');

            $component = new NoticeTable;

            try {
                $component->archive($notice->id);
                $this->fail('Expected archive() to abort with 403 for a suborg-scoped admin.');
            } catch (HttpException $e) {
                $this->assertSame(403, $e->getStatusCode());
            }

            $this->assertSame('draft', Notice::withoutGlobalScopes()->findOrFail($notice->id)->publish_status);
        });
    }

    // -----------------------------------------------------------------
    // 3. NoticeDeliveryReport (list + retryDispatch)
    // -----------------------------------------------------------------

    public function test_master_admin_can_mount_notice_delivery_report(): void
    {
        $tenant = $this->createTestTenant();
        $tenant->run(function (): void {
            $this->freshState();

            $admin = AdminUser::factory()->create(['sub_org_id' => null]);
            $this->grantPermission($admin, 'cms.notices.manage');
            $this->actingAs($admin, 'admin');

            $component = new NoticeDeliveryReport;
            $component->mount();

            $this->addToAssertionCount(1);
        });
    }

    public function test_suborg_scoped_admin_cannot_mount_notice_delivery_report(): void
    {
        $tenant = $this->createTestTenant();
        $tenant->run(function (): void {
            $this->freshState();

            $branch = $this->makeBranch();
            $admin = AdminUser::factory()->create(['sub_org_id' => $branch->id]);
            $this->grantPermission($admin, 'cms.notices.manage');
            $this->actingAs($admin, 'admin');

            $component = new NoticeDeliveryReport;

            try {
                $component->mount();
                $this->fail('Expected mount() to abort with 403 for a suborg-scoped admin.');
            } catch (HttpException $e) {
                $this->assertSame(403, $e->getStatusCode());
            }
        });
    }

    /**
     * The ownership/existence guard: guardMasterOnly() runs BEFORE the
     * Notice lookup in retryDispatch(), so a suborg-scoped admin gets the
     * identical 403 whether $noticeId exists or not -- an arbitrary/guessed
     * id can't be used to probe existence of another suborg's (or master's)
     * notices via a 403-vs-404 timing/response difference.
     */
    public function test_suborg_scoped_admin_cannot_retry_dispatch_even_for_a_nonexistent_notice(): void
    {
        $tenant = $this->createTestTenant();
        $tenant->run(function (): void {
            $this->freshState();

            $branch = $this->makeBranch();
            $admin = AdminUser::factory()->create(['sub_org_id' => $branch->id]);
            $this->grantPermission($admin, 'cms.notices.manage');
            $this->grantPermission($admin, 'cms.notices.publish');
            $this->actingAs($admin, 'admin');

            $component = new NoticeDeliveryReport;

            try {
                $component->retryDispatch(999999);
                $this->fail('Expected retryDispatch() to abort with 403 before ever looking up the notice.');
            } catch (HttpException $e) {
                $this->assertSame(403, $e->getStatusCode());
            }
        });
    }

    public function test_master_admin_can_retry_dispatch(): void
    {
        $tenant = $this->createTestTenant();
        $tenant->run(function (): void {
            $this->freshState();
            Event::fake([NoticePublished::class]);

            $notice = Notice::factory()->create([
                'sub_org_id' => null,
                'title_en' => 'Retry notice',
                'publish_status' => 'published',
                'published_at' => now(),
            ]);

            $admin = AdminUser::factory()->create(['sub_org_id' => null]);
            $this->grantPermission($admin, 'cms.notices.manage');
            $this->grantPermission($admin, 'cms.notices.publish');
            $this->actingAs($admin, 'admin');

            $component = new NoticeDeliveryReport;
            $component->retryDispatch($notice->id);

            Event::assertDispatched(NoticePublished::class);
        });
    }

    // -----------------------------------------------------------------
    // 4. AdminDashboardService::recentNotices (shared dashboard widget)
    // -----------------------------------------------------------------

    public function test_dashboard_recent_notices_unfiltered_when_no_admin_authenticated(): void
    {
        $tenant = $this->createTestTenant();
        $tenant->run(function (): void {
            $this->freshState();

            Notice::factory()->create([
                'sub_org_id' => null,
                'publish_status' => 'published',
                'published_at' => now(),
                'title_en' => 'Global notice',
            ]);

            $data = (new AdminDashboardService)->data();

            $this->assertTrue(collect($data['recentNotices'])->pluck('title_en')->contains('Global notice'));
        });
    }

    public function test_dashboard_recent_notices_are_unfiltered_for_master_admin(): void
    {
        $tenant = $this->createTestTenant();
        $tenant->run(function (): void {
            $this->freshState();

            $branch = $this->makeBranch();
            Notice::factory()->create(['sub_org_id' => $branch->id, 'publish_status' => 'published', 'published_at' => now(), 'title_en' => 'Branch notice']);
            Notice::factory()->create(['sub_org_id' => null, 'publish_status' => 'published', 'published_at' => now(), 'title_en' => 'Master notice']);

            $admin = AdminUser::factory()->create(['sub_org_id' => null]);
            $this->actingAs($admin, 'admin');

            $data = (new AdminDashboardService)->data();
            $titles = collect($data['recentNotices'])->pluck('title_en');

            $this->assertTrue($titles->contains('Branch notice'));
            $this->assertTrue($titles->contains('Master notice'));
        });
    }

    public function test_dashboard_recent_notices_are_empty_for_suborg_scoped_admin(): void
    {
        $tenant = $this->createTestTenant();
        $tenant->run(function (): void {
            $this->freshState();

            $branch = $this->makeBranch();
            Notice::factory()->create(['sub_org_id' => $branch->id, 'publish_status' => 'published', 'published_at' => now(), 'title_en' => 'Branch notice']);
            Notice::factory()->create(['sub_org_id' => null, 'publish_status' => 'published', 'published_at' => now(), 'title_en' => 'Master notice']);

            $admin = AdminUser::factory()->create(['sub_org_id' => $branch->id]);
            $this->actingAs($admin, 'admin');

            $data = (new AdminDashboardService)->data();

            $this->assertCount(0, $data['recentNotices']);
        });
    }
}
