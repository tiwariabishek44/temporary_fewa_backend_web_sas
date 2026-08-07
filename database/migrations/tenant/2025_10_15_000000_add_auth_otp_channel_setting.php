<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        if (! DB::table('app_settings')->where('key', 'auth.otp_channel')->exists()) {
            DB::table('app_settings')->insert([
                'key' => 'auth.otp_channel',
                'value_string' => 'email',
                'value_int' => null,
                'value_bool' => null,
                'value_json' => null,
                'updated_by' => null,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        DB::table('app_settings')->where('key', 'auth.otp_channel')->delete();
    }
};
