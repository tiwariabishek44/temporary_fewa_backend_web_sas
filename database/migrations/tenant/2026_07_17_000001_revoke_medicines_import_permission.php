<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Wave 1B: revoke and delete the `medicines.import` permission.
 *
 * The admin CSV ImportWizard is deleted (spec §4.1). Removing the row from
 * MedicinePermissionsSeeder stops NEW tenants from getting it, but the seeder
 * uses updateOrCreate and never deletes — so every tenant that has already run
 * it keeps the permission row AND its role grants forever. That is
 * `reference_install_only_seeder_trap` in mirror image: the seeder edit alone is
 * a no-op in production. This data migration is the actual fix (spec §4.3(b)).
 *
 * Unlike `2026_07_12_000002_revoke_id_cards_design_from_tenant_roles` — which
 * kept the permission row because a live guard still referenced it — this DOES
 * delete the row: nothing references `medicines.import` any more. The route host
 * no longer admits it and no component checks it, so a lingering row would only
 * offer admins a permission that grants nothing.
 *
 * `role_has_permissions.permission_id` is ON DELETE CASCADE, so deleting the
 * permission would clear the grants on its own. They are deleted EXPLICITLY
 * anyway: the migration must not silently depend on FK configuration that a
 * future schema change could alter, and the explicit delete also covers
 * `admin_user_has_permissions` (direct per-admin grants), which the spec's
 * "permission_role grants" phrasing overlooks.
 *
 * REVERSIBLE — but note the spec (§4.3(b)) says reversal means "re-running the
 * seeder". That is no longer true: the same wave deletes the seeder's
 * `medicines.import` line, so re-running it would restore NOTHING. down()
 * therefore reconstructs the exact pre-migration seeder state itself: the
 * permission row plus the superadmin role grant the seeder used to sync.
 * Direct per-admin-user grants were operator-custom and are not restored.
 *
 * Data migration only (no schema change) → no tenant-schema.sql regen expected.
 * Runs once per tenant DB via tenants:migrate. Idempotent in both directions:
 * deleting absent rows is a no-op, and re-insertion is insertOrIgnore-guarded.
 */
return new class extends Migration
{
    private const PERMISSION = 'medicines.import';

    private const DISPLAY_NAME = 'Bulk-import medicines via CSV';

    private const GROUP = 'medicines';

    /** Roles the seeder historically granted the permission to (for reversal). */
    private const HISTORICAL_ROLES = ['superadmin'];

    public function up(): void
    {
        if (! $this->tablesReady()) {
            return;
        }

        $permissionId = DB::table('permissions')->where('name', self::PERMISSION)->value('id');

        if ($permissionId === null) {
            return;
        }

        DB::table('role_has_permissions')->where('permission_id', $permissionId)->delete();
        DB::table('admin_user_has_permissions')->where('permission_id', $permissionId)->delete();
        DB::table('permissions')->where('id', $permissionId)->delete();
    }

    public function down(): void
    {
        if (! $this->tablesReady()) {
            return;
        }

        $now = now();

        DB::table('permissions')->insertOrIgnore([
            'name' => self::PERMISSION,
            'display_name' => self::DISPLAY_NAME,
            'group' => self::GROUP,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $permissionId = DB::table('permissions')->where('name', self::PERMISSION)->value('id');

        if ($permissionId === null) {
            return;
        }

        $roleIds = DB::table('roles')
            ->whereIn('name', self::HISTORICAL_ROLES)
            ->pluck('id');

        foreach ($roleIds as $roleId) {
            DB::table('role_has_permissions')->insertOrIgnore([
                'role_id' => $roleId,
                'permission_id' => $permissionId,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }

    private function tablesReady(): bool
    {
        return Schema::hasTable('permissions')
            && Schema::hasTable('roles')
            && Schema::hasTable('role_has_permissions')
            && Schema::hasTable('admin_user_has_permissions');
    }
};
