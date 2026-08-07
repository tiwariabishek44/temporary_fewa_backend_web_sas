<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private array $oldPermissionNames = [
        'settings.documents.manage',
        'settings.theme.manage',
        'settings.general.manage',
        'settings.integrations.manage',
        'settings.security.manage',
        'settings.renewal.manage',
        'localization.edit',
    ];

    public function up(): void
    {
        // 1. Create the new unified permission (skip if already exists)
        $newPermission = DB::table('permissions')->where('name', 'settings.manage')->first();

        if (! $newPermission) {
            $newPermissionId = DB::table('permissions')->insertGetId([
                'name' => 'settings.manage',
                'display_name' => 'Manage all settings',
                'group' => 'settings',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        } else {
            $newPermissionId = $newPermission->id;
        }

        // 2. Get IDs of old permissions
        $oldPermissionIds = DB::table('permissions')
            ->whereIn('name', $this->oldPermissionNames)
            ->pluck('id');

        if ($oldPermissionIds->isEmpty()) {
            return;
        }

        // 3. Grant settings.manage to every role that had any of the old permissions
        $roleIds = DB::table('role_has_permissions')
            ->whereIn('permission_id', $oldPermissionIds)
            ->distinct()
            ->pluck('role_id');

        foreach ($roleIds as $roleId) {
            DB::table('role_has_permissions')->insertOrIgnore([
                'role_id' => $roleId,
                'permission_id' => $newPermissionId,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        // 4. Grant settings.manage to every admin user that had any of the old permissions directly
        $adminUserIds = DB::table('admin_user_has_permissions')
            ->whereIn('permission_id', $oldPermissionIds)
            ->distinct()
            ->pluck('admin_user_id');

        foreach ($adminUserIds as $adminUserId) {
            DB::table('admin_user_has_permissions')->insertOrIgnore([
                'admin_user_id' => $adminUserId,
                'permission_id' => $newPermissionId,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        // 5. Delete old permissions (cascadeOnDelete cleans junction tables)
        DB::table('permissions')
            ->whereIn('name', $this->oldPermissionNames)
            ->delete();
    }

    public function down(): void
    {
        // 1. Recreate the old permissions
        $oldPermissions = [
            ['name' => 'settings.documents.manage', 'display_name' => 'Manage document settings', 'group' => 'settings'],
            ['name' => 'settings.theme.manage', 'display_name' => 'Manage theme settings', 'group' => 'settings'],
            ['name' => 'settings.general.manage', 'display_name' => 'Manage general settings', 'group' => 'settings'],
            ['name' => 'settings.integrations.manage', 'display_name' => 'Manage integration settings', 'group' => 'settings'],
            ['name' => 'settings.security.manage', 'display_name' => 'Manage security settings & blocked IPs', 'group' => 'settings'],
            ['name' => 'settings.renewal.manage', 'display_name' => 'Manage renewal automation settings', 'group' => 'settings'],
            ['name' => 'localization.edit', 'display_name' => 'Edit localization settings', 'group' => 'settings'],
        ];

        $oldPermissionIds = [];
        foreach ($oldPermissions as $perm) {
            $oldPermissionIds[] = DB::table('permissions')->insertGetId(array_merge($perm, [
                'created_at' => now(),
                'updated_at' => now(),
            ]));
        }

        // 2. Grant all old permissions to anyone who has settings.manage
        $newPermission = DB::table('permissions')->where('name', 'settings.manage')->first();

        if (! $newPermission) {
            return;
        }

        $roleIds = DB::table('role_has_permissions')
            ->where('permission_id', $newPermission->id)
            ->pluck('role_id');

        foreach ($roleIds as $roleId) {
            foreach ($oldPermissionIds as $oldId) {
                DB::table('role_has_permissions')->insertOrIgnore([
                    'role_id' => $roleId,
                    'permission_id' => $oldId,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        }

        $adminUserIds = DB::table('admin_user_has_permissions')
            ->where('permission_id', $newPermission->id)
            ->pluck('admin_user_id');

        foreach ($adminUserIds as $adminUserId) {
            foreach ($oldPermissionIds as $oldId) {
                DB::table('admin_user_has_permissions')->insertOrIgnore([
                    'admin_user_id' => $adminUserId,
                    'permission_id' => $oldId,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        }

        // 3. Delete the unified permission
        DB::table('permissions')->where('name', 'settings.manage')->delete();
    }
};
