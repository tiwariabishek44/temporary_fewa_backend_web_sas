<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('home_pages', function (Blueprint $table) {
            $table->text('vision_en')->nullable()->after('who_image_alt_ne');
            $table->text('vision_ne')->nullable()->after('vision_en');
            $table->text('mission_en')->nullable()->after('vision_ne');
            $table->text('mission_ne')->nullable()->after('mission_en');
            $table->text('objectives_en')->nullable()->after('mission_ne');
            $table->text('objectives_ne')->nullable()->after('objectives_en');
        });
    }

    public function down(): void
    {
        Schema::table('home_pages', function (Blueprint $table) {
            $table->dropColumn([
                'vision_en',
                'vision_ne',
                'mission_en',
                'mission_ne',
                'objectives_en',
                'objectives_ne',
            ]);
        });
    }
};
