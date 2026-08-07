<?php

namespace Tests\Feature\Database;

use App\Models\AdminUser;
use Database\Seeders\SuperAdminSeeder;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class SuperAdminSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_superadmin_seeder_is_idempotent(): void
    {
        $this->seed(SuperAdminSeeder::class);
        $this->seed(SuperAdminSeeder::class);

        $admin = AdminUser::where('username', 'superadmin')->first();

        $this->assertNotNull($admin);
        $this->assertTrue(Hash::check(env('SUPERADMIN_PASSWORD', 'ChangeMe!123'), $admin->password));
        $this->assertSame(1, AdminUser::where('username', 'superadmin')->count());
    }
}
