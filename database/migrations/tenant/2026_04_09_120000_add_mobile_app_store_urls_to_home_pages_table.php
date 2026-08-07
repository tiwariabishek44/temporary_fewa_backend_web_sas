<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('home_pages', function (Blueprint $table) {
            $table->string('mobile_app_ios_url', 500)->nullable()->after('mobile_app_cta_url');
            $table->string('mobile_app_android_url', 500)->nullable()->after('mobile_app_ios_url');
        });
    }

    public function down(): void
    {
        Schema::table('home_pages', function (Blueprint $table) {
            $table->dropColumn(['mobile_app_ios_url', 'mobile_app_android_url']);
        });
    }
};
