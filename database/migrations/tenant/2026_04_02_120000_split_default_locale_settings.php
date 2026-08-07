<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $existing = DB::table('app_settings')
            ->where('key', 'i18n.default_locale')
            ->value('value_string') ?? 'en';

        foreach (['i18n.default_locale_web', 'i18n.default_locale_app'] as $key) {
            DB::table('app_settings')->updateOrInsert(
                ['key' => $key],
                [
                    'value_string' => $existing,
                    'value_int' => null,
                    'value_bool' => null,
                    'value_json' => null,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]
            );
        }
    }

    public function down(): void
    {
        DB::table('app_settings')
            ->whereIn('key', ['i18n.default_locale_web', 'i18n.default_locale_app'])
            ->delete();
    }
};
