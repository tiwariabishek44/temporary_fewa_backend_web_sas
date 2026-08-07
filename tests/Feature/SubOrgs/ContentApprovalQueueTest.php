<?php

namespace Tests\Feature\SubOrgs;

use App\Livewire\Admin\SubOrgs\ContentApprovalQueue;
use App\Models\AdminUser;
use App\Models\AppSetting;
use App\Models\News;
use App\Models\Notice;
use App\Models\Permission;
use App\Models\SubOrg;
use App\Models\SubOrgSharingPolicy;
use App\Support\Settings\Settings;
use App\Support\SubOrgs\SubOrgContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Livewire\Livewire;
use Stancl\Tenancy\Events\TenantCreated;
use Stancl\Tenancy\Events\TenantDeleted;
use Stancl\Tenancy\Middleware\InitializeTenancyByDomainOrSubdomain;
use Stancl\Tenancy\Middleware\PreventAccessFromCentralDomains;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\Feature\Tenancy\CreatesTenant;
use Tests\TestCase;

/**
 * Task 12 (Sub-Orgs SP1 Phase A): master-only approval queue for content a
 * suborg admin "submitted up" (share_scope = submitted_up). Mirrors
 * SubOrgAdminUiTest's idioms -- HTTP-smoke for the route-level module gate +
 * master-only guard, Livewire::test() for approve/reject.
 */
class ContentApprovalQueueTest extends TestCase
{
    use CreatesTenant, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Event::fake([TenantCreated::class, TenantDeleted::class]);

        $this->withoutMiddleware([
            PreventAccessFromCentralDomains::class,
            InitializeTenancyByDomainOrSubdomain::class,
        ]);

        Settings::flushCache();
    }

    protected function tearDown(): void
    {
        SubOrgContext::clear();
        Settings::flushCache();
        parent::tearDown();
    }

    // -----------------------------------------------------------------
    // HTTP smoke: route-level module gate + master-only guard
    // -----------------------------------------------------------------

    public function test_master_admin_with_module_on_and_permission_can_see_queue(): void
    {
        $this->installSuborgsModule();
        $admin = $this->adminWith(['suborgs.manage']);

        $this->actingAs($admin, 'admin')
            ->get('/admin/sub-orgs/approvals')
            ->assertOk();
    }

    public function test_route_404s_when_module_off(): void
    {
        AppSetting::query()->updateOrCreate(['key' => 'modules.suborgs'], ['value_bool' => false]);
        Settings::flushCache();

        $admin = $this->adminWith(['suborgs.manage']);

        $this->actingAs($admin, 'admin')
            ->get('/admin/sub-orgs/approvals')
            ->assertNotFound();
    }

    public function test_admin_without_permission_is_forbidden(): void
    {
        $this->installSuborgsModule();
        $admin = $this->adminWith([]);

        $this->actingAs($admin, 'admin')
            ->get('/admin/sub-orgs/approvals')
            ->assertForbidden();
    }

    public function test_suborg_scoped_admin_is_forbidden_even_with_permission(): void
    {
        $this->installSuborgsModule();
        $subOrg = SubOrg::withoutEvents(fn () => SubOrg::create(['slug' => 'branch', 'name_en' => 'Branch', 'status' => 'active']));
        $admin = $this->adminWith(['suborgs.manage'], subOrgId: $subOrg->id);

        $this->actingAs($admin, 'admin')
            ->get('/admin/sub-orgs/approvals')
            ->assertForbidden();
    }

    // -----------------------------------------------------------------
    // ContentApprovalQueue component behaviour
    // -----------------------------------------------------------------

    private function freshState(): void
    {
        DB::table('sub_orgs')->delete();
        DB::table('sub_org_sharing_policies')->delete();
        News::withoutGlobalScopes()->delete();
        Notice::withoutGlobalScopes()->delete();
    }

    public function test_submitted_up_news_appears_in_the_queue(): void
    {
        $tenant = $this->createTestTenant();
        $tenant->update(['max_suborgs' => 5]);

        $tenant->run(function (): void {
            $this->freshState();

            $branch = SubOrg::create(['slug' => 'branch', 'name_en' => 'Branch', 'status' => 'active']);
            News::factory()->create(['sub_org_id' => $branch->id, 'share_scope' => 'submitted_up', 'title_en' => 'Up for review']);

            $admin = AdminUser::factory()->create(['sub_org_id' => null]);
            $this->grantPermission($admin, 'suborgs.manage');
            $this->actingAs($admin, 'admin');

            Livewire::test(ContentApprovalQueue::class)
                ->assertSee('Up for review');
        });
    }

    public function test_submitted_up_notice_also_appears_in_the_queue(): void
    {
        $tenant = $this->createTestTenant();
        $tenant->update(['max_suborgs' => 5]);

        $tenant->run(function (): void {
            $this->freshState();

            $branch = SubOrg::create(['slug' => 'branch', 'name_en' => 'Branch', 'status' => 'active']);
            Notice::factory()->create(['sub_org_id' => $branch->id, 'share_scope' => 'submitted_up', 'title_en' => 'Notice pending review']);

            $admin = AdminUser::factory()->create(['sub_org_id' => null]);
            $this->grantPermission($admin, 'suborgs.manage');
            $this->actingAs($admin, 'admin');

            Livewire::test(ContentApprovalQueue::class)
                ->assertSee('Notice pending review');
        });
    }

    public function test_non_submitted_items_do_not_appear_in_the_queue(): void
    {
        $tenant = $this->createTestTenant();
        $tenant->update(['max_suborgs' => 5]);

        $tenant->run(function (): void {
            $this->freshState();

            $branch = SubOrg::create(['slug' => 'branch', 'name_en' => 'Branch', 'status' => 'active']);
            News::factory()->create(['sub_org_id' => $branch->id, 'share_scope' => 'suborg_private', 'title_en' => 'Private draft']);
            News::factory()->create(['sub_org_id' => null, 'share_scope' => 'master_all', 'title_en' => 'Master broadcast news']);

            $admin = AdminUser::factory()->create(['sub_org_id' => null]);
            $this->grantPermission($admin, 'suborgs.manage');
            $this->actingAs($admin, 'admin');

            Livewire::test(ContentApprovalQueue::class)
                ->assertDontSee('Private draft')
                ->assertDontSee('Master broadcast news');
        });
    }

    public function test_queue_excludes_module_when_policy_is_not_on_approval(): void
    {
        $tenant = $this->createTestTenant();
        $tenant->update(['max_suborgs' => 5]);

        $tenant->run(function (): void {
            $this->freshState();

            SubOrgSharingPolicy::updateOrCreate(['module_key' => 'news', 'direction' => 'suborg_to_master'], ['mode' => 'allow']);

            $branch = SubOrg::create(['slug' => 'branch', 'name_en' => 'Branch', 'status' => 'active']);
            News::factory()->create(['sub_org_id' => $branch->id, 'share_scope' => 'submitted_up', 'title_en' => 'Should be excluded']);

            $admin = AdminUser::factory()->create(['sub_org_id' => null]);
            $this->grantPermission($admin, 'suborgs.manage');
            $this->actingAs($admin, 'admin');

            Livewire::test(ContentApprovalQueue::class)
                ->assertDontSee('Should be excluded');
        });
    }

    public function test_master_approve_makes_item_visible_to_sibling(): void
    {
        $tenant = $this->createTestTenant();
        $tenant->update(['max_suborgs' => 5]);

        $tenant->run(function (): void {
            $this->freshState();

            $branch = SubOrg::create(['slug' => 'branch', 'name_en' => 'Branch', 'status' => 'active']);
            $sibling = SubOrg::create(['slug' => 'sibling', 'name_en' => 'Sibling', 'status' => 'active']);
            $news = News::factory()->create(['sub_org_id' => $branch->id, 'share_scope' => 'submitted_up', 'title_en' => 'Announcement']);

            $admin = AdminUser::factory()->create(['sub_org_id' => null]);
            $this->grantPermission($admin, 'suborgs.manage');
            $this->actingAs($admin, 'admin');

            Livewire::test(ContentApprovalQueue::class)
                ->call('approve', 'news', $news->id)
                ->assertHasNoErrors();

            $this->assertDatabaseHas('news', [
                'id' => $news->id,
                'sub_org_id' => null,
                'share_scope' => 'master_all',
            ]);

            SubOrgContext::set($sibling->fresh());

            $this->assertContains('Announcement', News::pluck('title_en')->all());
        });
    }

    public function test_master_reject_returns_item_to_suborg_private(): void
    {
        $tenant = $this->createTestTenant();
        $tenant->update(['max_suborgs' => 5]);

        $tenant->run(function (): void {
            $this->freshState();

            $branch = SubOrg::create(['slug' => 'branch', 'name_en' => 'Branch', 'status' => 'active']);
            $news = News::factory()->create(['sub_org_id' => $branch->id, 'share_scope' => 'submitted_up', 'title_en' => 'Rejected item']);

            $admin = AdminUser::factory()->create(['sub_org_id' => null]);
            $this->grantPermission($admin, 'suborgs.manage');
            $this->actingAs($admin, 'admin');

            Livewire::test(ContentApprovalQueue::class)
                ->call('reject', 'news', $news->id)
                ->assertHasNoErrors()
                ->assertDontSee('Rejected item');

            $this->assertDatabaseHas('news', [
                'id' => $news->id,
                'sub_org_id' => $branch->id,
                'share_scope' => 'suborg_private',
            ]);
        });
    }

    public function test_suborg_scoped_admin_cannot_approve(): void
    {
        $tenant = $this->createTestTenant();
        $tenant->update(['max_suborgs' => 5]);

        $tenant->run(function (): void {
            $this->freshState();

            $branch = SubOrg::create(['slug' => 'branch', 'name_en' => 'Branch', 'status' => 'active']);
            $news = News::factory()->create(['sub_org_id' => $branch->id, 'share_scope' => 'submitted_up', 'title_en' => 'Announcement']);

            $admin = AdminUser::factory()->create(['sub_org_id' => $branch->id]);
            $this->grantPermission($admin, 'suborgs.manage');
            $this->actingAs($admin, 'admin');

            $component = new ContentApprovalQueue;

            try {
                $component->approve('news', $news->id);
                $this->fail('Expected approve() to abort with 403 for a suborg-scoped admin.');
            } catch (HttpException $e) {
                $this->assertSame(403, $e->getStatusCode());
            }

            $this->assertDatabaseHas('news', ['id' => $news->id, 'share_scope' => 'submitted_up']);
        });
    }

    public function test_suborg_scoped_admin_cannot_reject(): void
    {
        $tenant = $this->createTestTenant();
        $tenant->update(['max_suborgs' => 5]);

        $tenant->run(function (): void {
            $this->freshState();

            $branch = SubOrg::create(['slug' => 'branch', 'name_en' => 'Branch', 'status' => 'active']);
            $news = News::factory()->create(['sub_org_id' => $branch->id, 'share_scope' => 'submitted_up', 'title_en' => 'Announcement']);

            $admin = AdminUser::factory()->create(['sub_org_id' => $branch->id]);
            $this->grantPermission($admin, 'suborgs.manage');
            $this->actingAs($admin, 'admin');

            $component = new ContentApprovalQueue;

            try {
                $component->reject('news', $news->id);
                $this->fail('Expected reject() to abort with 403 for a suborg-scoped admin.');
            } catch (HttpException $e) {
                $this->assertSame(403, $e->getStatusCode());
            }

            $this->assertDatabaseHas('news', ['id' => $news->id, 'share_scope' => 'submitted_up']);
        });
    }

    // -----------------------------------------------------------------
    // Helpers
    // -----------------------------------------------------------------

    private function installSuborgsModule(): void
    {
        AppSetting::query()->updateOrCreate(['key' => 'modules.suborgs'], ['value_bool' => true]);
        Settings::flushCache();
    }

    /**
     * @param  list<string>  $permissions
     */
    private function adminWith(array $permissions, ?int $subOrgId = null): AdminUser
    {
        $admin = AdminUser::factory()->create(['sub_org_id' => $subOrgId]);

        foreach ($permissions as $name) {
            $this->grantPermission($admin, $name);
        }

        return $admin;
    }

    private function grantPermission(AdminUser $admin, string $name): void
    {
        $permission = Permission::query()->firstOrCreate(
            ['name' => $name],
            ['display_name' => ucfirst(str_replace('.', ' ', $name)), 'group' => 'suborgs'],
        );

        $admin->permissions()->syncWithoutDetaching([$permission->id]);
    }
}
