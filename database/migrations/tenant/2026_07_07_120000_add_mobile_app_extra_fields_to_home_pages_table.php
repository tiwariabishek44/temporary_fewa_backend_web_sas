<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('home_pages', function (Blueprint $table) {
            $table->string('mobile_app_image_2_path')->nullable()->after('mobile_app_image_alt_ne');
            $table->string('mobile_app_image_2_alt_en', 160)->nullable()->after('mobile_app_image_2_path');
            $table->string('mobile_app_image_2_alt_ne', 160)->nullable()->after('mobile_app_image_2_alt_en');
            $table->string('mobile_app_apk_url', 500)->nullable()->after('mobile_app_image_2_alt_ne');
        });
    }

    public function down(): void
    {
        Schema::table('home_pages', function (Blueprint $table) {
            $table->dropColumn([
                'mobile_app_image_2_path',
                'mobile_app_image_2_alt_en',
                'mobile_app_image_2_alt_ne',
                'mobile_app_apk_url',
            ]);
        });
    }
};
