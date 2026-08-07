<?php

namespace Database\Seeders;

use App\Models\SuperadminUser;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class SuperadminUserSeeder extends Seeder
{
    public function run(): void
    {
        SuperadminUser::firstOrCreate(
            ['email' => 'superadmin@fewaoms.com'],
            [
                'name' => 'Super Admin',
                'password' => Hash::make('password'),
                'is_active' => true,
            ]
        );
    }
}
