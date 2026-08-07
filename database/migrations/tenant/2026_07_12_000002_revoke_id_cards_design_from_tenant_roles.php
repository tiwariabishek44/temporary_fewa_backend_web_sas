<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * T5: revoke `id_cards.design` from existing tenant role/admin assignments.
 *
 * ID-card design is now assigned centrally by the platform superadmin. The
 * RolesAndPermissionsSeeder change stops NEW tenants from being granted
 * `id_cards.design`, but the seeder only runs at provision time — existing
 * tenants keep the grant until this data migration removes it on deploy.
 *
 * The `id_cards.design` PERMISSION row is intentionally LEFT IN PLACE (it is
 * still referenced by the tenant designer's server-side authorize guard and
 * could be re-used by future superadmin flows) — only the tenant-side grants
 * are withdrawn. `id_cards.generate` is untouched, so members keep getting
 * cards issued.
 *
 * Data migration only (no schema change) → no tenant-schema.sql regen needed.
 * Runs once per tenant DB via tenants:migrate. Idempotent: deleting absent
 * rows is a no-op.
 */
return new class extends Migration
{
    private const PERMISSION = 'id_cards.design';

    /** Roles the seeder historically granted the permission to (for reversal). */
    private const HISTORICAL_ROLES = ['superadmin', 'membership_officer'];

    public function up(): void
    {
        if (! $this->tablesReady()) {
            return;
        }

        $permissionId = DB::table('permissions')->where('name', self::PERMISSION)->value('id');

        if ($permissionId === null) {
            return;
        }

        // Withdraw from every role that currently has it (incl. the tenant
        // "superadmin" owner role) and from any direct admin-user grant.
        DB::table('role_has_permissions')->where('permission_id', $permissionId)->delete();
        DB::table('admin_user_has_permissions')->where('permission_id', $permissionId)->delete();
    }

    public function down(): void
    {
        if (! $this->tablesReady()) {
            return;
        }

        $permissionId = DB::table('permissions')->where('name', self::PERMISSION)->value('id');

        if ($permissionId === null) {
            return;
        }

        // Restore the role-level grants to their pre-migration (seeder-defined)
        // state. Direct per-admin-user grants were custom and are not restored.
        $roleIds = DB::table('roles')
            ->whereIn('name', self::HISTORICAL_ROLES)
            ->pluck('id');

        foreach ($roleIds as $roleId) {
            DB::table('role_has_permissions')->insertOrIgnore([
                'role_id' => $roleId,
                'permission_id' => $permissionId,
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
