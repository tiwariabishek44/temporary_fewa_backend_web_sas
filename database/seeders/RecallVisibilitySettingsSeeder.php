<?php

namespace Database\Seeders;

use App\Models\AppSetting;
use App\Support\Settings\Settings;
use Illuminate\Database\Seeder;

class RecallVisibilitySettingsSeeder extends Seeder
{
    public function run(): void
    {
        // Set each key only if no row exists yet — never overwrite an admin's choice.
        AppSetting::query()->firstOrCreate(
            ['key' => 'recall.audience_scope'],
            ['value_string' => 'registered'],
        );

        AppSetting::query()->firstOrCreate(
            ['key' => 'business_directory.audience_scope'],
            ['value_string' => 'registered'],
        );

        Settings::flushCache();
    }
}
