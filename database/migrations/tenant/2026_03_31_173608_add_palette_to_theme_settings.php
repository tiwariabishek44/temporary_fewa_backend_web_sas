<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('theme_settings')->updateOrInsert(
            ['key' => 'theme.palette'],
            ['value_string' => 'ocean-blue', 'created_at' => now(), 'updated_at' => now()]
        );
    }

    public function down(): void
    {
        DB::table('theme_settings')->where('key', 'theme.palette')->delete();
    }
};
