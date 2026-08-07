<?php

namespace Database\Seeders;

use App\Models\SavingSchemeCategory;
use Illuminate\Database\Seeder;

class SavingSchemeCategorySeeder extends Seeder
{
    public function run(): void
    {
        $categories = [
            ['name_en' => 'Regular Saving', 'name_ne' => 'नियमित बचत', 'position' => 10],
            ['name_en' => 'Compulsory Saving', 'name_ne' => 'अनिवार्य बचत', 'position' => 20],
            ['name_en' => 'Fixed Deposit', 'name_ne' => 'मुद्दती बचत', 'position' => 30],
            ['name_en' => 'Child Saving', 'name_ne' => 'बाल बचत', 'position' => 40],
        ];

        foreach ($categories as $c) {
            SavingSchemeCategory::query()->firstOrCreate(
                ['name_en' => $c['name_en']],
                ['name_ne' => $c['name_ne'], 'position' => $c['position'], 'is_active' => true],
            );
        }
    }
}
