<?php

namespace Database\Seeders;

use App\Models\AdminUser;
use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class SuperAdminSeeder extends Seeder
{
    public function run(): void
    {
        $password = (string) env('SUPERADMIN_PASSWORD', 'ChangeMe!123');

        AdminUser::query()->updateOrCreate(
            ['username' => 'superadmin'],
            [
                'name' => 'Super Admin',
                'email' => env('SUPERADMIN_EMAIL', 'superadmin@example.com'),
                'password' => Hash::make($password),
                'is_active' => true,
            ],
        );

        $admin = AdminUser::query()->where('username', 'superadmin')->firstOrFail();
        $superadminRole = Role::query()->where('name', 'superadmin')->first();

        if ($superadminRole) {
            $admin->roles()->syncWithoutDetaching([$superadminRole->id]);
        }

        $allPermissionIds = Permission::query()->pluck('id')->all();
        if (! empty($allPermissionIds)) {
            $admin->permissions()->syncWithoutDetaching($allPermissionIds);
        }
    }
}
