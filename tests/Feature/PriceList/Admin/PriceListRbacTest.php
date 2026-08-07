<?php

namespace Tests\Feature\PriceList\Admin;

use App\Livewire\Admin\PriceList\CategoriesPage;
use App\Livewire\Admin\PriceList\PriceGridPage;
use App\Models\AdminUser;
use App\Models\Permission;
use App\Models\PriceItem;
use App\Models\Role;
use Database\Seeders\PriceListPermissionsSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\Event;
use Livewire\Livewire;
use Stancl\Tenancy\Events\TenantCreated;
use Stancl\Tenancy\Events\TenantDeleted;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * Granular RBAC tests for the Price List module.
 *
 * These tests FAIL if the three price_list.* permissions are not created in
 * the tenant DB — they explicitly assert on seeded permission rows rather than
 * calling Permission::firstOrCreate() inline. This is the critical gap
 * identified in the C1 review finding: permissions declared in config/modules.php
 * but never seeded meant granular (non-superadmin) RBAC was impossible.
 */
class PriceListRbacTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Event::fake([TenantCreated::class, TenantDeleted::class]);

        // Seed permissions the same way production does — via RolesAndPermissionsSeeder.
        // If the price_list.* entries are absent from the seeder, the tests below
        // will fail at Permission::where('name', ...)->firstOrFail().
        $this->seed(RolesAndPermissionsSeeder::class);
    }

    // ── 1. Permissions actually exist in the DB after seeding ──────────────

    public function test_price_list_view_permission_is_seeded(): void
    {
        $this->assertDatabaseHas('permissions', ['name' => 'price_list.view']);
    }

    public function test_price_list_manage_permission_is_seeded(): void
    {
        $this->assertDatabaseHas('permissions', ['name' => 'price_list.manage']);
    }

    public function test_price_list_categories_manage_permission_is_seeded(): void
    {
        $this->assertDatabaseHas('permissions', ['name' => 'price_list.categories.manage']);
    }

    // ── 2. Superadmin role receives all three permissions ──────────────────

    public function test_superadmin_role_has_price_list_view_permission(): void
    {
        $superadmin = Role::query()->where('name', 'superadmin')->firstOrFail();
        $perm = Permission::query()->where('name', 'price_list.view')->firstOrFail();

        $this->assertTrue(
            $superadmin->permissions()->where('permission_id', $perm->id)->exists(),
            'superadmin role should have price_list.view after RolesAndPermissionsSeeder'
        );
    }

    public function test_superadmin_role_has_price_list_manage_permission(): void
    {
        $superadmin = Role::query()->where('name', 'superadmin')->firstOrFail();
        $perm = Permission::query()->where('name', 'price_list.manage')->firstOrFail();

        $this->assertTrue(
            $superadmin->permissions()->where('permission_id', $perm->id)->exists(),
            'superadmin role should have price_list.manage after RolesAndPermissionsSeeder'
        );
    }

    public function test_superadmin_role_has_price_list_categories_manage_permission(): void
    {
        $superadmin = Role::query()->where('name', 'superadmin')->firstOrFail();
        $perm = Permission::query()->where('name', 'price_list.categories.manage')->firstOrFail();

        $this->assertTrue(
            $superadmin->permissions()->where('permission_id', $perm->id)->exists(),
            'superadmin role should have price_list.categories.manage after RolesAndPermissionsSeeder'
        );
    }

    // ── 3. Non-superadmin admin with only price_list.view can load the grid ─

    public function test_view_only_admin_can_load_price_grid(): void
    {
        $admin = $this->makeAdminWithSeededPermission('price_list.view');

        Livewire::test(PriceGridPage::class)->assertOk();
    }

    // ── 4. View-only admin cannot call saveRow (mutation blocked) ──────────

    public function test_view_only_admin_cannot_save_row(): void
    {
        $admin = $this->makeAdminWithSeededPermission('price_list.view');

        $item = PriceItem::create([
            'name_en'    => 'View Only Item',
            'is_active'  => true,
            'sort_order' => 0,
        ]);

        $component = new PriceGridPage;
        $component->mount();

        $this->expectException(\Symfony\Component\HttpKernel\Exception\HttpException::class);
        $component->saveRow($item->id);
    }

    public function test_view_only_admin_save_row_is_403(): void
    {
        $admin = $this->makeAdminWithSeededPermission('price_list.view');

        $item = PriceItem::create([
            'name_en'    => 'View Only Item 2',
            'is_active'  => true,
            'sort_order' => 0,
        ]);

        try {
            $component = new PriceGridPage;
            $component->mount();
            $component->saveRow($item->id);
            $this->fail('Expected saveRow() to abort with 403.');
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }
    }

    // ── 5. Admin with NO price_list permissions is blocked from the grid ───

    public function test_admin_with_no_price_list_perms_cannot_mount_grid(): void
    {
        $admin = AdminUser::factory()->create();
        session()->start();
        $this->actingAs($admin, 'admin');

        try {
            $component = new PriceGridPage;
            $component->mount();
            $this->fail('Expected mount() to abort with 403.');
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }
    }

    public function test_admin_with_no_price_list_perms_cannot_mount_categories(): void
    {
        $admin = AdminUser::factory()->create();
        session()->start();
        $this->actingAs($admin, 'admin');

        try {
            $component = new CategoriesPage;
            $component->mount();
            $this->fail('Expected mount() to abort with 403.');
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }
    }

    // ── 6. PriceListPermissionsSeeder idempotency (backfill seeder) ────────

    public function test_price_list_permissions_seeder_is_idempotent(): void
    {
        // Run the backfill seeder twice — must not throw and permission count stays 3.
        $seeder = new PriceListPermissionsSeeder;
        $seeder->run();
        $seeder->run();

        $count = Permission::query()
            ->whereIn('name', ['price_list.view', 'price_list.manage', 'price_list.categories.manage'])
            ->count();

        $this->assertSame(3, $count);
    }

    // ── Helpers ────────────────────────────────────────────────────────────

    /**
     * Create an admin user and attach a SEEDED permission (via its DB row, not
     * inline firstOrCreate). If the permission does not exist in the DB the
     * test will fail here with a ModelNotFoundException, proving the seeder gap.
     */
    private function makeAdminWithSeededPermission(string $permissionName): AdminUser
    {
        $admin = AdminUser::factory()->create();

        // Intentionally uses firstOrFail — if the permission was not seeded by
        // RolesAndPermissionsSeeder, this throws and the test fails with a clear
        // "No query results" message rather than silently creating the permission.
        $permission = Permission::query()->where('name', $permissionName)->firstOrFail();

        $admin->permissions()->syncWithoutDetaching([$permission->id]);

        session()->start();
        $this->actingAs($admin, 'admin');

        return $admin;
    }
}
