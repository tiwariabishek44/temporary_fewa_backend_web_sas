<?php

namespace Database\Seeders;

use App\Support\Theme\ColorPalette;
use App\Support\Theme\Theme;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class ThemeSettingsSeeder extends Seeder
{
    public function run(): void
    {
        $settings = [
            'theme.palette' => ['value_string' => ColorPalette::DEFAULT],
            'theme.logo.ratio' => ['value_string' => Theme::LOGO_RATIO_DEFAULT],
            'icon.style' => ['value_string' => 'outline'],
            'theme.logo.primary_path' => ['value_string' => null],
            'theme.logo.favicon_path' => ['value_string' => null],
        ];

        foreach ($settings as $key => $values) {
            DB::table('theme_settings')->updateOrInsert(
                ['key' => $key],
                array_merge($values, ['updated_by' => null, 'updated_at' => now(), 'created_at' => now()])
            );
        }

        // Flush the per-tenant theme cache so reseeds (e.g., tenant
        // provisioning or factory replays) are immediately visible to the
        // PublicCacheControl / theme blade helpers.
        Theme::clear();
    }
}
