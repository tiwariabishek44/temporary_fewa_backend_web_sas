<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Backfill the `board.manage` / `board.publish` permissions for ALREADY-installed
 * tenants.
 *
 * A new admin authoring surface (Board Members + Vision page) was added and gated
 * behind the pre-existing `board.manage` permission. RolesAndPermissionsSeeder
 * already defines these permissions and grants them to the `superadmin` and
 * `board_editor` roles — but the seeder ONLY runs at tenant provision time. Any
 * tenant provisioned before the permission rows were seeded (or before the
 * board_editor grant landed) would never receive them, leaving the new screens
 * dark for every non-owner content editor forever. (Tenant "superadmin" owners
 * bypass permission checks via AdminUser::hasPermission(), so they can already
 * see the screens; this migration exists so delegated editors can too, and to
 * close the well-known install-only-seeder gap.)
 *
 * This is the tenant DATA MIGRATION prescribed for that gap: it runs once per
 * tenant DB via `tenants:migrate` on deploy. Idempotent — updateOrCreate on the
 * permission rows and insertOrIgnore on the role grants make re-runs a no-op.
 *
 * Data-only (no schema change) → no tenant-schema.sql regeneration needed.
 */
return new class extends Migration
{
    /** Permission name => display name (mirrors RolesAndPermissionsSeeder). */
    private const PERMISSIONS = [
        'board.manage' => 'Manage board members and vision pages',
        'board.publish' => 'Publish board content',
    ];

    /** Roles the seeder grants these permissions to. */
    private const ROLES = ['superadmin', 'board_editor'];

    public function up(): void
    {
        if (! $this->tablesReady()) {
            return;
        }

        foreach (self::PERMISSIONS as $name => $displayName) {
            // Ensure the permission row exists without clobbering an existing one.
            $permissionId = DB::table('permissions')->where('name', $name)->value('id');

            if ($permissionId === null) {
                $permissionId = DB::table('permissions')->insertGetId([
                    'name' => $name,
                    'display_name' => $displayName,
                    'group' => 'content',
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            $roleIds = DB::table('roles')->whereIn('name', self::ROLES)->pluck('id');

            foreach ($roleIds as $roleId) {
                DB::table('role_has_permissions')->insertOrIgnore([
                    'role_id' => $roleId,
                    'permission_id' => $permissionId,
                ]);
            }
        }
    }

    public function down(): void
    {
        // Non-destructive by design: the permissions are part of the standard
        // seeder catalog and other roles/admins may legitimately depend on them.
        // Reversing the grant risks removing a permission a tenant configured by
        // hand, so this migration is intentionally irreversible.
    }

    private function tablesReady(): bool
    {
        return Schema::hasTable('permissions')
            && Schema::hasTable('roles')
            && Schema::hasTable('role_has_permissions');
    }
};
