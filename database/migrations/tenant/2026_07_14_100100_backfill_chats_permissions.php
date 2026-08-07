<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Backfill the `chats.*` permissions + role grants on EXISTING tenants.
 *
 * Second half of the install-only seeder trap behind the chat outage. Reopening
 * the module gate (see 2026_07_14_100000_reconcile_chats_module_mirror) is not
 * enough on its own: `/admin/chats` is also gated on
 * `admin.permission:chats.manage`, and RolesAndPermissionsSeeder — which defines
 * the `chats.*` permissions and grants them — only runs at PROVISION time. A
 * tenant provisioned before a given `chats.*` permission was added to that
 * seeder never receives the row or the grant, so a non-superadmin admin would
 * still hit a 403 from RequireAdminPermission with the module fully enabled.
 *
 * Observed on the local `ncda` (healthcare/pharma) tenant: `chats.manage` and
 * `chats.settings` exist, but `chats.moderate` and `chats.suspend` — added to
 * the seeder later — are ABSENT. Same trap, different rows.
 *
 * Mirrors the seeder's intent exactly (no gate is widened):
 *   - tenant `superadmin` role  → all four `chats.*` (it receives every
 *     permission except `id_cards.design`).
 *   - `membership_officer` role → `chats.manage` only.
 *   - No other role gains anything; no permission is created that the seeder
 *     does not already define for new tenants.
 *
 * Data migration only (no schema change) → no tenant-schema.sql regen needed.
 * Idempotent: updateOrCreate / insertOrIgnore make re-runs a no-op.
 */
return new class extends Migration
{
    /** @var array<string, array{display_name: string, roles: list<string>}> */
    private const PERMISSIONS = [
        'chats.manage' => [
            'display_name' => 'Manage chats',
            'roles' => ['superadmin', 'membership_officer'],
        ],
        'chats.settings' => [
            'display_name' => 'Manage chat settings',
            'roles' => ['superadmin'],
        ],
        'chats.moderate' => [
            'display_name' => 'Moderate chat messages and join requests',
            'roles' => ['superadmin'],
        ],
        'chats.suspend' => [
            'display_name' => 'Suspend users from chats',
            'roles' => ['superadmin'],
        ],
    ];

    public function up(): void
    {
        if (! $this->tablesReady()) {
            return;
        }

        foreach (self::PERMISSIONS as $name => $spec) {
            $permissionId = DB::table('permissions')->where('name', $name)->value('id');

            if ($permissionId === null) {
                $permissionId = DB::table('permissions')->insertGetId([
                    'name' => $name,
                    'display_name' => $spec['display_name'],
                    'group' => 'chats',
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            $roleIds = DB::table('roles')->whereIn('name', $spec['roles'])->pluck('id');

            foreach ($roleIds as $roleId) {
                DB::table('role_has_permissions')->insertOrIgnore([
                    'role_id' => $roleId,
                    'permission_id' => $permissionId,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        }
    }

    public function down(): void
    {
        if (! $this->tablesReady()) {
            return;
        }

        // Withdraw the grants this migration could have added. The permission
        // ROWS are intentionally left in place: they are referenced by the
        // Livewire chat components' server-side guards, and dropping them would
        // cascade-delete grants that predate this migration.
        foreach (self::PERMISSIONS as $name => $spec) {
            $permissionId = DB::table('permissions')->where('name', $name)->value('id');

            if ($permissionId === null) {
                continue;
            }

            $roleIds = DB::table('roles')->whereIn('name', $spec['roles'])->pluck('id');

            DB::table('role_has_permissions')
                ->where('permission_id', $permissionId)
                ->whereIn('role_id', $roleIds)
                ->delete();
        }
    }

    private function tablesReady(): bool
    {
        return Schema::hasTable('permissions')
            && Schema::hasTable('roles')
            && Schema::hasTable('role_has_permissions');
    }
};
