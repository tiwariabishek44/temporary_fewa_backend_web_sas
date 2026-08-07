<?php

use App\Models\AppSetting;
use App\Support\Settings\Settings;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        $defaults = [
            'features.dashboard.show_downloads' => ['value_bool' => true],
            'features.dashboard.show_notifications' => ['value_bool' => true],
            'banners.allowed_slots' => ['value_json' => [
                'web_home_top',
                'web_notices_sidebar',
                'dashboard_top',
                'app_home_top',
            ]],
        ];

        foreach ($defaults as $key => $values) {
            AppSetting::query()->updateOrCreate(['key' => $key], $values);
        }

        Settings::flushCache();
    }

    public function down(): void
    {
        AppSetting::query()
            ->whereIn('key', [
                'features.dashboard.show_downloads',
                'features.dashboard.show_notifications',
                'banners.allowed_slots',
            ])->delete();

        Settings::flushCache();
    }
};
