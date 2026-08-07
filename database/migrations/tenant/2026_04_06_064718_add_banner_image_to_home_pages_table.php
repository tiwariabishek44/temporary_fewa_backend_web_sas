<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Replace multiple sliding banners with a single banner image on the home_pages table.
     */
    public function up(): void
    {
        Schema::table('home_pages', function (Blueprint $table) {
            $table->string('banner_image_path')->nullable()->after('id');
            $table->string('banner_image_alt_en')->nullable()->after('banner_image_path');
            $table->string('banner_image_alt_ne')->nullable()->after('banner_image_alt_en');
        });

        // Migrate first active banner image into the new column
        $rows = DB::table('home_pages')->select('id')->get();
        foreach ($rows as $row) {
            $banner = DB::table('home_page_banners')
                ->where('home_page_id', $row->id)
                ->where('is_active', true)
                ->orderBy('order_index')
                ->first();

            if ($banner) {
                DB::table('home_pages')->where('id', $row->id)->update([
                    'banner_image_path' => $banner->image_path,
                    'banner_image_alt_en' => $banner->image_alt_en,
                    'banner_image_alt_ne' => $banner->image_alt_ne,
                ]);
            }
        }
    }

    public function down(): void
    {
        Schema::table('home_pages', function (Blueprint $table) {
            $table->dropColumn(['banner_image_path', 'banner_image_alt_en', 'banner_image_alt_ne']);
        });
    }
};
