<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('home_pages', function (Blueprint $table): void {
            $table->boolean('mobile_app_is_active')->default(true)->after('latest_news_limit');
            $table->string('mobile_app_title_en', 160)->nullable()->after('mobile_app_is_active');
            $table->string('mobile_app_title_ne', 160)->nullable()->after('mobile_app_title_en');
            $table->text('mobile_app_body_en')->nullable()->after('mobile_app_title_ne');
            $table->text('mobile_app_body_ne')->nullable()->after('mobile_app_body_en');
            $table->string('mobile_app_cta_label_en', 80)->nullable()->after('mobile_app_body_ne');
            $table->string('mobile_app_cta_label_ne', 80)->nullable()->after('mobile_app_cta_label_en');
            $table->string('mobile_app_cta_url', 500)->nullable()->after('mobile_app_cta_label_ne');
            $table->string('mobile_app_image_path')->nullable()->after('mobile_app_cta_url');
            $table->string('mobile_app_image_alt_en', 160)->nullable()->after('mobile_app_image_path');
            $table->string('mobile_app_image_alt_ne', 160)->nullable()->after('mobile_app_image_alt_en');
        });
    }

    public function down(): void
    {
        Schema::table('home_pages', function (Blueprint $table): void {
            $table->dropColumn([
                'mobile_app_is_active',
                'mobile_app_title_en',
                'mobile_app_title_ne',
                'mobile_app_body_en',
                'mobile_app_body_ne',
                'mobile_app_cta_label_en',
                'mobile_app_cta_label_ne',
                'mobile_app_cta_url',
                'mobile_app_image_path',
                'mobile_app_image_alt_en',
                'mobile_app_image_alt_ne',
            ]);
        });
    }
};
