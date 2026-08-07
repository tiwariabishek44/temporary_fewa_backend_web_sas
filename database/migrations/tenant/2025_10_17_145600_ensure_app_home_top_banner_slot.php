<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $now = now();

        $payload = [
            'name_en' => 'App Home Top',
            'name_ne' => 'एप होम माथि',
            'max_items' => 5,
            'is_active' => true,
            'updated_at' => $now,
        ];

        $slot = DB::table('banner_slots')
            ->where('code', 'app_home_top')
            ->first();

        if ($slot === null) {
            DB::table('banner_slots')->insert(array_merge(
                ['code' => 'app_home_top', 'created_at' => $now],
                $payload,
            ));

            return;
        }

        DB::table('banner_slots')
            ->where('code', 'app_home_top')
            ->update($payload);
    }

    public function down(): void
    {
        // Intentionally left blank: removing the slot would break the CMS slider.
    }
};

