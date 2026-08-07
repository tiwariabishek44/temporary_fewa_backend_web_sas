<?php

namespace Database\Seeders;

use App\Models\BannerSlot;
use Illuminate\Database\Seeder;

class BannerSlotSeeder extends Seeder
{
    public function run(): void
    {
        $slots = [
            ['code' => 'web_home_top', 'name_en' => 'Home Top', 'name_ne' => 'होम माथि', 'max_items' => 3],
            ['code' => 'web_notices_sidebar', 'name_en' => 'Notices Sidebar', 'name_ne' => 'सूचना साइडबार', 'max_items' => 2],
            ['code' => 'dashboard_top', 'name_en' => 'Dashboard Top', 'name_ne' => 'ड्यासबोर्ड माथि', 'max_items' => 2],
            ['code' => 'app_home_top', 'name_en' => 'App Home Top', 'name_ne' => 'एप होम माथि', 'max_items' => 5],
        ];

        foreach ($slots as $slot) {
            BannerSlot::query()->updateOrCreate(
                ['code' => $slot['code']],
                [
                    'name_en' => $slot['name_en'],
                    'name_ne' => $slot['name_ne'],
                    'max_items' => $slot['max_items'],
                    'is_active' => true,
                ],
            );
        }
    }
}
