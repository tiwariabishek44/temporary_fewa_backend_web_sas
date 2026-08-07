<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class MembershipSeed extends Seeder
{
    public function run(): void
    {
        $this->call([
            MembershipTypeSeeder::class,
            DevelopmentMembershipSeeder::class,
        ]);
    }
}
