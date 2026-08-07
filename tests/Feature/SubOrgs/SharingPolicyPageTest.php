<?php

namespace Tests\Feature\SubOrgs;

use App\Livewire\Admin\SubOrgs\SharingPolicyPage;
use App\Models\AdminUser;
use App\Models\AppSetting;
use App\Models\Permission;
use App\Models\SubOrg;
use App\Models\SubOrgSharingPolicy;
use App\Support\Settings\Settings;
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
 * Task 10 (Sub-Orgs SP1 Phase A): master-only sharing-policy matrix admin
 * screen. Mirrors SubOrgAdminUiTest's idioms -- HTTP-smoke for the route-level
 * module gate + master-only guard, Livewire::test() for the mutating action.
 */
class SharingPolicyPageTest extends TestCase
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
        Settings::flushCache();
        parent::tearDown();
    }

    // -----------------------------------------------------------------
    // HTTP smoke: route-level module gate + master-only guard
    // -----------------------------------------------------------------

    public function test_master_admin_with_module_on_and_permission_can_see_sharing_page(): void
    {
        $this->installSuborgsModule();
        $admin = $this->adminWith(['suborgs.manage']);

        $this->actingAs($admin, 'admin')
            ->get('/admin/sub-orgs/sharing')
            ->assertOk();
    }

    public function test_route_404s_when_module_off(): void
    {
        // Explicitly force OFF (order-independent), mirroring SubOrgAdminUiTest.
        AppSetting::query()->updateOrCreate(['key' => 'modules.suborgs'], ['value_bool' => false]);
        Settings::flushCache();

        $admin = $this->adminWith(['suborgs.manage']);

        $this->actingAs($admin, 'admin')
            ->get('/admin/sub-orgs/sharing')
            ->assertNotFound();
    }

    public function test_admin_without_permission_is_forbidden(): void
    {
        $this->installSuborgsModule();
        $admin = $this->adminWith([]);

        $this->actingAs($admin, 'admin')
            ->get('/admin/sub-orgs/sharing')
            ->assertForbidden();
    }

    public function test_suborg_scoped_admin_is_forbidden_even_with_permission(): void
    {
        $this->installSuborgsModule();
        $subOrg = SubOrg::withoutEvents(fn () => SubOrg::create(['slug' => 'branch', 'name_en' => 'Branch', 'status' => 'active']));
        $admin = $this->adminWith(['suborgs.manage'], subOrgId: $subOrg->id);

        $this->actingAs($admin, 'admin')
            ->get('/admin/sub-orgs/sharing')
            ->assertForbidden();
    }

    // -----------------------------------------------------------------
    // SharingPolicyPage component behaviour
    // -----------------------------------------------------------------

    public function test_grid_seeds_from_config_defaults_when_no_override_exists(): void
    {
        $tenant = $this->createTestTenant();

        $tenant->run(function (): void {
            DB::table('sub_org_sharing_policies')->delete();

            $admin = AdminUser::factory()->create(['sub_org_id' => null]);
            $this->grantPermission($admin, 'suborgs.manage');
            $this->actingAs($admin, 'admin');

            $component = Livewire::test(SharingPolicyPage::class);

            $this->assertSame('allow', $component->get('modes')['news']['master_to_suborg']);
            $this->assertSame('deny', $component->get('modes')['news']['suborg_to_suborg']);
            $this->assertSame('on_approval', $component->get('modes')['news']['suborg_to_master']);
        });
    }

    public function test_master_admin_can_update_a_sharing_policy_mode(): void
    {
        $tenant = $this->createTestTenant();

        $tenant->run(function (): void {
            DB::table('sub_org_sharing_policies')->delete();

            $admin = AdminUser::factory()->create(['sub_org_id' => null]);
            $this->grantPermission($admin, 'suborgs.manage');
            $this->actingAs($admin, 'admin');

            Livewire::test(SharingPolicyPage::class)
                ->call('updateMode', 'news', 'suborg_to_suborg', 'allow')
                ->assertHasNoErrors();

            $this->assertDatabaseHas('sub_org_sharing_policies', [
                'module_key' => 'news',
                'direction' => 'suborg_to_suborg',
                'mode' => 'allow',
            ]);

            $this->assertSame('allow', SubOrgSharingPolicy::mode('news', 'suborg_to_suborg'));
        });
    }

    public function test_invalid_module_direction_or_mode_is_silently_ignored(): void
    {
        $tenant = $this->createTestTenant();

        $tenant->run(function (): void {
            DB::table('sub_org_sharing_policies')->delete();

            $admin = AdminUser::factory()->create(['sub_org_id' => null]);
            $this->grantPermission($admin, 'suborgs.manage');
            $this->actingAs($admin, 'admin');

            Livewire::test(SharingPolicyPage::class)
                ->call('updateMode', 'not_a_module', 'suborg_to_suborg', 'allow')
                ->assertHasNoErrors();

            Livewire::test(SharingPolicyPage::class)
                ->call('updateMode', 'news', 'suborg_to_suborg', 'not_a_mode')
                ->assertHasNoErrors();

            $this->assertDatabaseMissing('sub_org_sharing_policies', ['module_key' => 'not_a_module']);
            $this->assertDatabaseMissing('sub_org_sharing_policies', ['mode' => 'not_a_mode']);
        });
    }

    public function test_suborg_scoped_admin_cannot_mount_the_page(): void
    {
        $tenant = $this->createTestTenant();
        $tenant->update(['max_suborgs' => 5]);

        $tenant->run(function (): void {
            DB::table('sub_orgs')->delete();

            $subOrg = SubOrg::create(['slug' => 'branch', 'name_en' => 'Branch', 'status' => 'active']);
            $admin = AdminUser::factory()->create(['sub_org_id' => $subOrg->id]);
            $this->grantPermission($admin, 'suborgs.manage');
            $this->actingAs($admin, 'admin');

            $component = new SharingPolicyPage;

            try {
                $component->mount();
                $this->fail('Expected mount() to abort with 403 for a suborg-scoped admin.');
            } catch (HttpException $e) {
                $this->assertSame(403, $e->getStatusCode());
            }
        });
    }

    public function test_suborg_scoped_admin_cannot_update_mode(): void
    {
        $tenant = $this->createTestTenant();
        $tenant->update(['max_suborgs' => 5]);

        $tenant->run(function (): void {
            DB::table('sub_orgs')->delete();
            DB::table('sub_org_sharing_policies')->delete();

            $subOrg = SubOrg::create(['slug' => 'branch', 'name_en' => 'Branch', 'status' => 'active']);
            $admin = AdminUser::factory()->create(['sub_org_id' => $subOrg->id]);
            $this->grantPermission($admin, 'suborgs.manage');
            $this->actingAs($admin, 'admin');

            $component = new SharingPolicyPage;

            try {
                $component->updateMode('news', 'suborg_to_suborg', 'allow');
                $this->fail('Expected updateMode() to abort with 403 for a suborg-scoped admin.');
            } catch (HttpException $e) {
                $this->assertSame(403, $e->getStatusCode());
            }

            $this->assertDatabaseMissing('sub_org_sharing_policies', ['module_key' => 'news', 'direction' => 'suborg_to_suborg']);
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
