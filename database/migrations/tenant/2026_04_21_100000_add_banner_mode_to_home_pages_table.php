<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('home_pages', function (Blueprint $table): void {
            $table->string('banner_mode', 10)->default('single')->after('id'); // single | slider
        });

        Schema::table('home_page_banners', function (Blueprint $table): void {
            $table->string('mobile_image_path')->nullable()->after('image_path');
        });
    }

    public function down(): void
    {
        Schema::table('home_pages', function (Blueprint $table): void {
            $table->dropColumn('banner_mode');
        });

        Schema::table('home_page_banners', function (Blueprint $table): void {
            $table->dropColumn('mobile_image_path');
        });
    }
};
