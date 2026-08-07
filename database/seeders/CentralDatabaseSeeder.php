<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class CentralDatabaseSeeder extends Seeder
{
    /**
     * Seed the central database with initial superadmin and first tenant.
     */
    public function run(): void
    {
        $this->call([
            LanguageSeeder::class,
            SuperadminUserSeeder::class,
            FirstTenantSeeder::class,
            PublicPlansSeeder::class,
            MarketingContentSeeder::class,
        ]);
    }
}
