<?php

namespace Tests\Feature\SubOrgs;

use App\Livewire\Admin\SubOrgs\SubOrgForm;
use App\Models\AdminUser;
use App\Models\Permission;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Livewire\Livewire;
use Stancl\Tenancy\Events\TenantCreated;
use Stancl\Tenancy\Events\TenantDeleted;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\Feature\Tenancy\CreatesTenant;
use Tests\TestCase;

/**
 * Task D7 (Sub-Orgs Phase D plan, docs/superpowers/plans/2026-07-06-suborgs-
 * phaseD-nested-host.md §3.3 + task D7): wires `ReservedLabelGuard::
 * suborgSlugCollidesWithTenant()` (D5) into `SubOrgForm::isReservedSlug()` so
 * a sub-org slug can never collide with ANY top-level tenant's slug (not just
 * the parent tenant's own slug, which `SubOrgAdminUiTest` already covered pre-
 * Phase-D) or a reserved central label — the reverse direction of the same
 * cross-tenant fallback-boot hazard D6 closes for tenant creation (plan §3.1).
 *
 * Mirrors SubOrgAdminUiTest's CreatesTenant + $tenant->run() harness (sub_orgs
 * lives in the tenant DB; tenants live centrally, so ReservedLabelGuard's
 * Tenant::query() call works from inside $tenant->run() via stancl's forced
 * central connection on the Tenant model, the same as ReservedLabelGuardTest).
 */
class SubOrgSlugCollisionGuardTest extends TestCase
{
    use CreatesTenant, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Event::fake([TenantCreated::class, TenantDeleted::class]);
    }

    public function test_suborg_slug_colliding_with_another_tenants_slug_is_rejected(): void
    {
        // A different top-level tenant already owns the slug 'uae'.
        $this->createTestTenant('uae');

        $tenant = $this->createTestTenant('acme');
        $tenant->update(['max_suborgs' => 5]);

        $tenant->run(function (): void {
            DB::table('sub_orgs')->delete();

            $admin = AdminUser::factory()->create(['sub_org_id' => null]);
            $this->grantPermission($admin, 'suborgs.manage');
            $this->actingAs($admin, 'admin');

            Livewire::test(SubOrgForm::class)
                ->set('slug', 'uae')
                ->set('name_en', 'Should Fail')
                ->call('save')
                ->assertHasErrors(['slug']);

            $this->assertDatabaseMissing('sub_orgs', ['slug' => 'uae']);
        });
    }

    public function test_suborg_slug_using_a_reserved_central_word_is_rejected(): void
    {
        $tenant = $this->createTestTenant('acme');
        $tenant->update(['max_suborgs' => 5]);

        $tenant->run(function (): void {
            DB::table('sub_orgs')->delete();

            $admin = AdminUser::factory()->create(['sub_org_id' => null]);
            $this->grantPermission($admin, 'suborgs.manage');
            $this->actingAs($admin, 'admin');

            foreach (['app', 'admin', 'superadmin'] as $reserved) {
                Livewire::test(SubOrgForm::class)
                    ->set('slug', $reserved)
                    ->set('name_en', 'Should Fail')
                    ->call('save')
                    ->assertHasErrors(['slug']);

                $this->assertDatabaseMissing('sub_orgs', ['slug' => $reserved]);
            }
        });
    }

    public function test_suborg_slug_colliding_with_parents_own_slug_is_still_rejected(): void
    {
        // Pre-existing P0 behavior (SubOrgAdminUiTest::test_parent_tenant_
        // slug_is_rejected_as_a_suborg_slug) must keep passing once the guard
        // is folded in — ReservedLabelGuard::suborgSlugCollidesWithTenant()
        // matches ANY tenant slug, which includes the parent's own.
        $tenant = $this->createTestTenant('acme');
        $tenant->update(['max_suborgs' => 5]);

        $tenant->run(function (): void {
            DB::table('sub_orgs')->delete();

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

    public function test_clean_unique_suborg_slug_is_created(): void
    {
        $this->createTestTenant('uae');

        $tenant = $this->createTestTenant('acme');
        $tenant->update(['max_suborgs' => 5]);

        $tenant->run(function (): void {
            DB::table('sub_orgs')->delete();

            $admin = AdminUser::factory()->create(['sub_org_id' => null]);
            $this->grantPermission($admin, 'suborgs.manage');
            $this->actingAs($admin, 'admin');

            Livewire::test(SubOrgForm::class)
                ->set('slug', 'ktm')
                ->set('name_en', 'Kathmandu Branch')
                ->call('save')
                ->assertHasNoErrors();

            $this->assertDatabaseHas('sub_orgs', ['slug' => 'ktm', 'name_en' => 'Kathmandu Branch']);
        });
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
