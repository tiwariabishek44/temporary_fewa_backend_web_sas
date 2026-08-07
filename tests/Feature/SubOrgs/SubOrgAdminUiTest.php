<?php

namespace Tests\Feature\SubOrgs;

use App\Livewire\Admin\SubOrgs\SubOrgForm;
use App\Livewire\Admin\SubOrgs\SubOrgTable;
use App\Models\AdminUser;
use App\Models\AppSetting;
use App\Models\Permission;
use App\Models\SubOrg;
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
 * Task 11 (Sub-Organizations P0): master admin UI for managing
 * sub-organizations — list, create/edit, suspend/activate, appoint-admin.
 *
 * HTTP-smokes the full route (module gate + master-only guard) per repo
 * convention — Livewire::test() only renders fragments, so the route itself
 * is exercised over real HTTP (see reference_livewire_fullpage_testing_gap).
 * This harness has no real tenant domain to resolve, so the tenancy-by-domain
 * middleware is stripped for the HTTP tests, mirroring AdminPageTitlesTest.
 * Module on/off is toggled via the AppSetting mirror, mirroring
 * Admin/Recall/IndexPageTest.
 *
 * Form-level behaviour (create, reserved-slug rejection, cap-exceeded,
 * master-only guard) is covered via Livewire::test() / direct component
 * instantiation against SubOrgForm, inside CreatesTenant + $tenant->run() so
 * tenant()->max_suborgs resolves for SubOrgObserver (Task 10).
 */
class SubOrgAdminUiTest extends TestCase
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

    public function test_master_admin_with_module_on_and_permission_can_see_list(): void
    {
        $this->installSuborgsModule();
        $admin = $this->adminWith(['suborgs.manage']);

        $this->actingAs($admin, 'admin')
            ->get('/admin/sub-orgs')
            ->assertOk();
    }

    public function test_route_404s_when_module_off(): void
    {
        // Explicitly force the module OFF rather than relying on "no row = off":
        // other suborg test files commit module-install state to the shared
        // tenant test DB via the stancl 'tenant' connection (not transaction-
        // wrapped), so a leaked "on" could otherwise flip this to a 200. This
        // test does no $tenant->run(), so the default-connection write is safe
        // from the cross-connection lock contention a setUp-level delete caused.
        AppSetting::query()->updateOrCreate(['key' => 'modules.suborgs'], ['value_bool' => false]);
        Settings::flushCache();

        $admin = $this->adminWith(['suborgs.manage']);

        $this->actingAs($admin, 'admin')
            ->get('/admin/sub-orgs')
            ->assertNotFound();
    }

    public function test_admin_without_permission_is_forbidden(): void
    {
        $this->installSuborgsModule();
        $admin = $this->adminWith([]);

        $this->actingAs($admin, 'admin')
            ->get('/admin/sub-orgs')
            ->assertForbidden();
    }

    public function test_suborg_scoped_admin_is_forbidden_even_with_permission(): void
    {
        $this->installSuborgsModule();
        // This HTTP-smoke path boots no tenant, so tenant()->max_suborgs is null
        // (cap 0) and SubOrgObserver would block even the first create. The row
        // is incidental setup (we only need a suborg to scope the admin to), so
        // bypass the cap observer for it.
        $subOrg = SubOrg::withoutEvents(fn () => SubOrg::create(['slug' => 'branch', 'name_en' => 'Branch', 'status' => 'active']));
        $admin = $this->adminWith(['suborgs.manage'], subOrgId: $subOrg->id);

        $this->actingAs($admin, 'admin')
            ->get('/admin/sub-orgs')
            ->assertForbidden();
    }

    // -----------------------------------------------------------------
    // SubOrgForm component behaviour
    // -----------------------------------------------------------------

    public function test_master_admin_can_create_a_suborg(): void
    {
        $tenant = $this->createTestTenant();
        $tenant->update(['max_suborgs' => 5]);

        $tenant->run(function (): void {
            DB::table('sub_orgs')->delete();

            $admin = AdminUser::factory()->create(['sub_org_id' => null]);
            $this->grantPermission($admin, 'suborgs.manage');
            $this->actingAs($admin, 'admin');

            Livewire::test(SubOrgForm::class)
                ->set('slug', 'kathmandu')
                ->set('name_en', 'Kathmandu Branch')
                ->set('status', 'active')
                ->call('save')
                ->assertHasNoErrors();

            $this->assertDatabaseHas('sub_orgs', ['slug' => 'kathmandu', 'name_en' => 'Kathmandu Branch']);
        });
    }

    public function test_reserved_slug_is_rejected(): void
    {
        $tenant = $this->createTestTenant();
        $tenant->update(['max_suborgs' => 5]);

        $tenant->run(function (): void {
            $admin = AdminUser::factory()->create(['sub_org_id' => null]);
            $this->grantPermission($admin, 'suborgs.manage');
            $this->actingAs($admin, 'admin');

            Livewire::test(SubOrgForm::class)
                ->set('slug', 'admin')
                ->set('name_en', 'Should Fail')
                ->call('save')
                ->assertHasErrors(['slug']);

            $this->assertDatabaseMissing('sub_orgs', ['slug' => 'admin']);
        });
    }

    public function test_parent_tenant_slug_is_rejected_as_a_suborg_slug(): void
    {
        $tenant = $this->createTestTenant('acme');
        $tenant->update(['max_suborgs' => 5]);

        $tenant->run(function (): void {
            $admin = AdminUser::factory()->create(['sub_org_id' => null]);
            $this->grantPermission($admin, 'suborgs.manage');
            $this->actingAs($admin, 'admin');

            Livewire::test(SubOrgForm::class)
                ->set('slug', 'acme')
                ->set('name_en', 'Should Fail')
                ->call('save')
                ->assertHasErrors(['slug']);

            $this->assertDatabaseMissing('sub_orgs', ['slug' => 'acme']);
        });
    }

    /**
     * Regression test for the reserved-slug case-bypass finding: alpha_dash
     * (without :ascii) plus a case-sensitive isReservedSlug() comparison let
     * 'Admin'/'ACME' slip past both the reserved-word list and the parent
     * tenant's own slug (subdomain labels are case-insensitive, so this was
     * a real bypass). Covers both branches of isReservedSlug() in one test.
     */
    public function test_mixed_case_reserved_slug_and_parent_slug_are_rejected(): void
    {
        $tenant = $this->createTestTenant('Acme');
        $tenant->update(['max_suborgs' => 5]);

        $tenant->run(function (): void {
            DB::table('sub_orgs')->delete();

            $admin = AdminUser::factory()->create(['sub_org_id' => null]);
            $this->grantPermission($admin, 'suborgs.manage');
            $this->actingAs($admin, 'admin');

            // Mixed-case reserved word.
            Livewire::test(SubOrgForm::class)
                ->set('slug', 'Admin')
                ->set('name_en', 'Should Fail')
                ->call('save')
                ->assertHasErrors(['slug']);

            $this->assertDatabaseMissing('sub_orgs', ['slug' => 'Admin']);
            $this->assertDatabaseMissing('sub_orgs', ['slug' => 'admin']);

            // Mixed-case parent tenant slug ('Acme' tenant vs 'ACME' suborg slug).
            Livewire::test(SubOrgForm::class)
                ->set('slug', 'ACME')
                ->set('name_en', 'Should Fail Too')
                ->call('save')
                ->assertHasErrors(['slug']);

            $this->assertDatabaseMissing('sub_orgs', ['slug' => 'ACME']);
            $this->assertDatabaseMissing('sub_orgs', ['slug' => 'acme']);
        });
    }

    public function test_cap_exceeded_shows_friendly_error_instead_of_500(): void
    {
        $tenant = $this->createTestTenant();
        $tenant->update(['max_suborgs' => 1]);

        $tenant->run(function (): void {
            // Tenant-DB writes inside $tenant->run() commit for real and leak
            // across test methods (RefreshTwoDatabases only wraps [null,'central'])
            // — clear so a leaked suborg doesn't consume this test's cap of 1.
            DB::table('sub_orgs')->delete();

            SubOrg::create(['slug' => 'first', 'name_en' => 'First', 'status' => 'active']);

            $admin = AdminUser::factory()->create(['sub_org_id' => null]);
            $this->grantPermission($admin, 'suborgs.manage');
            $this->actingAs($admin, 'admin');

            Livewire::test(SubOrgForm::class)
                ->set('slug', 'second')
                ->set('name_en', 'Second')
                ->call('save')
                ->assertHasErrors(['slug']);

            $this->assertDatabaseMissing('sub_orgs', ['slug' => 'second']);
        });
    }

    public function test_suborg_scoped_admin_cannot_mount_the_form(): void
    {
        $tenant = $this->createTestTenant();
        $tenant->update(['max_suborgs' => 5]);

        $tenant->run(function (): void {
            DB::table('sub_orgs')->delete();

            $subOrg = SubOrg::create(['slug' => 'branch', 'name_en' => 'Branch', 'status' => 'active']);
            $admin = AdminUser::factory()->create(['sub_org_id' => $subOrg->id]);
            $this->grantPermission($admin, 'suborgs.manage');
            $this->actingAs($admin, 'admin');

            // Livewire::test() doesn't surface an abort()'d exception from
            // mount() cleanly, so instantiate directly and call mount(),
            // mirroring ProfessionalsPageTest::test_admin_without_any_permission_gets_403.
            $component = new SubOrgForm;

            try {
                $component->mount();
                $this->fail('Expected mount() to abort with 403 for a suborg-scoped admin.');
            } catch (HttpException $e) {
                $this->assertSame(403, $e->getStatusCode());
            }
        });
    }

    // -----------------------------------------------------------------
    // SubOrgTable mutating actions (toggleStatus / appointAdmin / unassignAdmin)
    // -----------------------------------------------------------------

    public function test_master_admin_can_toggle_suborg_status(): void
    {
        $tenant = $this->createTestTenant();
        $tenant->update(['max_suborgs' => 5]);

        $tenant->run(function (): void {
            DB::table('sub_orgs')->delete();

            $subOrg = SubOrg::create(['slug' => 'branch', 'name_en' => 'Branch', 'status' => 'active']);

            $admin = AdminUser::factory()->create(['sub_org_id' => null]);
            $this->grantPermission($admin, 'suborgs.manage');
            $this->actingAs($admin, 'admin');

            Livewire::test(SubOrgTable::class)
                ->call('toggleStatus', $subOrg->id)
                ->assertHasNoErrors();

            $this->assertDatabaseHas('sub_orgs', ['id' => $subOrg->id, 'status' => 'suspended']);
        });
    }

    public function test_suborg_scoped_admin_cannot_toggle_suborg_status(): void
    {
        $tenant = $this->createTestTenant();
        $tenant->update(['max_suborgs' => 5]);

        $tenant->run(function (): void {
            DB::table('sub_orgs')->delete();

            $subOrg = SubOrg::create(['slug' => 'branch', 'name_en' => 'Branch', 'status' => 'active']);
            $admin = AdminUser::factory()->create(['sub_org_id' => $subOrg->id]);
            $this->grantPermission($admin, 'suborgs.manage');
            $this->actingAs($admin, 'admin');

            // Mirrors test_suborg_scoped_admin_cannot_mount_the_form: instantiate
            // directly (skipping mount(), which shares the same guard) and call
            // the mutating method itself so the guard inside it is exercised.
            $component = new SubOrgTable;

            try {
                $component->toggleStatus($subOrg->id);
                $this->fail('Expected toggleStatus() to abort with 403 for a suborg-scoped admin.');
            } catch (HttpException $e) {
                $this->assertSame(403, $e->getStatusCode());
            }

            $subOrg->refresh();
            $this->assertSame('active', $subOrg->status);
        });
    }

    public function test_master_admin_can_appoint_admin_to_suborg(): void
    {
        $tenant = $this->createTestTenant();
        $tenant->update(['max_suborgs' => 5]);

        $tenant->run(function (): void {
            DB::table('sub_orgs')->delete();

            $subOrg = SubOrg::create(['slug' => 'branch', 'name_en' => 'Branch', 'status' => 'active']);

            $admin = AdminUser::factory()->create(['sub_org_id' => null]);
            $this->grantPermission($admin, 'suborgs.manage');
            $this->actingAs($admin, 'admin');

            $candidate = AdminUser::factory()->create(['sub_org_id' => null, 'is_active' => true]);

            Livewire::test(SubOrgTable::class)
                ->set("appointSelection.{$subOrg->id}", (string) $candidate->id)
                ->call('appointAdmin', $subOrg->id)
                ->assertHasNoErrors();

            $this->assertDatabaseHas('admin_users', ['id' => $candidate->id, 'sub_org_id' => $subOrg->id]);
        });
    }

    public function test_suborg_scoped_admin_cannot_appoint_admin_to_suborg(): void
    {
        $tenant = $this->createTestTenant();
        $tenant->update(['max_suborgs' => 5]);

        $tenant->run(function (): void {
            DB::table('sub_orgs')->delete();

            $subOrg = SubOrg::create(['slug' => 'branch', 'name_en' => 'Branch', 'status' => 'active']);
            $admin = AdminUser::factory()->create(['sub_org_id' => $subOrg->id]);
            $this->grantPermission($admin, 'suborgs.manage');
            $this->actingAs($admin, 'admin');

            $candidate = AdminUser::factory()->create(['sub_org_id' => null, 'is_active' => true]);

            $component = new SubOrgTable;
            $component->appointSelection[$subOrg->id] = (string) $candidate->id;

            try {
                $component->appointAdmin($subOrg->id);
                $this->fail('Expected appointAdmin() to abort with 403 for a suborg-scoped admin.');
            } catch (HttpException $e) {
                $this->assertSame(403, $e->getStatusCode());
            }

            $this->assertDatabaseHas('admin_users', ['id' => $candidate->id, 'sub_org_id' => null]);
        });
    }

    public function test_master_admin_can_unassign_admin_from_suborg(): void
    {
        $tenant = $this->createTestTenant();
        $tenant->update(['max_suborgs' => 5]);

        $tenant->run(function (): void {
            DB::table('sub_orgs')->delete();

            $subOrg = SubOrg::create(['slug' => 'branch', 'name_en' => 'Branch', 'status' => 'active']);

            $masterAdmin = AdminUser::factory()->create(['sub_org_id' => null]);
            $this->grantPermission($masterAdmin, 'suborgs.manage');
            $this->actingAs($masterAdmin, 'admin');

            $scopedAdmin = AdminUser::factory()->create(['sub_org_id' => $subOrg->id]);

            Livewire::test(SubOrgTable::class)
                ->call('unassignAdmin', $scopedAdmin->id)
                ->assertHasNoErrors();

            $this->assertDatabaseHas('admin_users', ['id' => $scopedAdmin->id, 'sub_org_id' => null]);
        });
    }

    public function test_suborg_scoped_admin_cannot_unassign_admin_from_suborg(): void
    {
        $tenant = $this->createTestTenant();
        $tenant->update(['max_suborgs' => 5]);

        $tenant->run(function (): void {
            DB::table('sub_orgs')->delete();

            $subOrg = SubOrg::create(['slug' => 'branch', 'name_en' => 'Branch', 'status' => 'active']);
            $admin = AdminUser::factory()->create(['sub_org_id' => $subOrg->id]);
            $this->grantPermission($admin, 'suborgs.manage');
            $this->actingAs($admin, 'admin');

            $scopedAdmin = AdminUser::factory()->create(['sub_org_id' => $subOrg->id]);

            $component = new SubOrgTable;

            try {
                $component->unassignAdmin($scopedAdmin->id);
                $this->fail('Expected unassignAdmin() to abort with 403 for a suborg-scoped admin.');
            } catch (HttpException $e) {
                $this->assertSame(403, $e->getStatusCode());
            }

            $this->assertDatabaseHas('admin_users', ['id' => $scopedAdmin->id, 'sub_org_id' => $subOrg->id]);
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
