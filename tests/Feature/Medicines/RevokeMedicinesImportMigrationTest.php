<?php

namespace Tests\Feature\Medicines;

use App\Models\AdminUser;
use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Stancl\Tenancy\Events\TenantCreated;
use Stancl\Tenancy\Events\TenantDeleted;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * WAVE 1B — proves the `medicines.import` revocation actually reaches a tenant.
 *
 * Deleting the row from MedicinePermissionsSeeder is NOT the fix. The seeder uses
 * updateOrCreate and never deletes, and it only runs at provision time — so every
 * tenant that already ran it keeps the permission AND its role grants forever.
 * The seeder edit alone is a no-op in production (`reference_install_only_seeder_trap`).
 * This tenant data migration is the half that does the work, so it needs a test
 * that starts from the state a REAL tenant is actually in: permission present,
 * granted to a role, and granted directly to an admin user.
 *
 * The migration is pure DATA (no DDL), so unlike DefinitionsHybridJsonMigrationTest
 * it needs no scratch database — nothing here implicitly commits the suite's
 * wrapping transaction.
 */
class RevokeMedicinesImportMigrationTest extends TestCase
{
    use RefreshDatabase;

    private const PERMISSION = 'medicines.import';

    protected function setUp(): void
    {
        parent::setUp();

        Event::fake([TenantCreated::class, TenantDeleted::class]);
    }

    private function migration(): Migration
    {
        return require database_path(
            'migrations/tenant/2026_07_17_000001_revoke_medicines_import_permission.php'
        );
    }

    /**
     * Reproduces a tenant that ran the OLD seeder: the permission exists and is
     * granted both via a role and directly to an admin user.
     *
     * @return array{0: Role, 1: Permission}
     */
    private function seedLegacyState(): array
    {
        $role = Role::query()->firstOrCreate(
            ['name' => 'superadmin'],
            ['display_name' => 'Superadmin'],
        );

        $permission = Permission::query()->create([
            'name' => self::PERMISSION,
            'display_name' => 'Bulk-import medicines via CSV',
            'group' => 'medicines',
        ]);

        $role->permissions()->syncWithoutDetaching([$permission->id]);

        return [$role, $permission];
    }

    public function test_up_deletes_the_permission_and_its_role_grants(): void
    {
        [$role, $permission] = $this->seedLegacyState();

        // Precondition — the grant really is there before we revoke it. Without
        // this, a migration that did nothing would still pass the asserts below.
        $this->assertContains(self::PERMISSION, $role->fresh()->permissions()->pluck('name')->all());

        $this->migration()->up();

        $this->assertDatabaseMissing('permissions', ['name' => self::PERMISSION]);

        $this->assertSame(
            0,
            DB::table('role_has_permissions')->where('permission_id', $permission->id)->count(),
            'The role grant survived the revocation.',
        );

        $this->assertNotContains(
            self::PERMISSION,
            $role->fresh()->permissions()->pluck('name')->all(),
            'The role can still exercise a permission that no longer exists.',
        );
    }

    public function test_up_deletes_direct_admin_user_grants(): void
    {
        [, $permission] = $this->seedLegacyState();

        // A per-admin grant, which the spec's "permission_role grants" phrasing
        // overlooks — the real pivot set is role_has_permissions +
        // admin_user_has_permissions.
        $admin = AdminUser::factory()->create();

        DB::table('admin_user_has_permissions')->insert([
            'admin_user_id' => $admin->id,
            'permission_id' => $permission->id,
        ]);

        $this->migration()->up();

        $this->assertSame(
            0,
            DB::table('admin_user_has_permissions')->where('permission_id', $permission->id)->count(),
            'A direct per-admin grant survived the revocation.',
        );
    }

    public function test_it_is_reversible(): void
    {
        [$role] = $this->seedLegacyState();

        $this->migration()->up();
        $this->assertDatabaseMissing('permissions', ['name' => self::PERMISSION]);

        $this->migration()->down();

        // The spec said reversal means "re-running the seeder". That is no longer
        // true — the same wave deletes the seeder's import line — so down() must
        // reconstruct the pre-migration state itself.
        $this->assertDatabaseHas('permissions', [
            'name' => self::PERMISSION,
            'group' => 'medicines',
        ]);

        $this->assertContains(
            self::PERMISSION,
            $role->fresh()->permissions()->pluck('name')->all(),
            'down() restored the permission row but not the role grant the seeder used to create.',
        );
    }

    public function test_up_is_idempotent_and_safe_on_a_tenant_that_never_had_the_permission(): void
    {
        // A tenant provisioned AFTER the seeder edit never had the row. The
        // migration still runs there and must not blow up.
        $this->assertDatabaseMissing('permissions', ['name' => self::PERMISSION]);

        $this->migration()->up();
        $this->migration()->up();

        $this->assertDatabaseMissing('permissions', ['name' => self::PERMISSION]);
    }

    public function test_down_is_idempotent(): void
    {
        $this->seedLegacyState();

        $this->migration()->up();
        $this->migration()->down();
        $this->migration()->down();

        $this->assertSame(
            1,
            Permission::query()->where('name', self::PERMISSION)->count(),
            'Re-running down() duplicated the permission row.',
        );
    }
}
