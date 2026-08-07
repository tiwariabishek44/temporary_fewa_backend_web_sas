<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Re-introduce fixed image columns on business_listings.
 *
 * Banner/profile images are first-class listing fields (not dynamic EAV
 * fields) so they round-trip in every listing API response. The
 * 2026_05_10 moderation migration dropped the original `banner_path` /
 * `profile_path`; this restores `banner_path` and adds `profile_image_path`
 * under the canonical names the API + Flutter contract now uses.
 *
 * hasColumn guards keep it idempotent across tenants whose schema history
 * varies (some never had the original columns).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('business_listings', function (Blueprint $table) {
            if (! Schema::hasColumn('business_listings', 'banner_path')) {
                $table->string('banner_path', 255)->nullable()->after('gps_lng');
            }
            if (! Schema::hasColumn('business_listings', 'profile_image_path')) {
                $table->string('profile_image_path', 255)->nullable()->after('banner_path');
            }
        });
    }

    public function down(): void
    {
        Schema::table('business_listings', function (Blueprint $table) {
            if (Schema::hasColumn('business_listings', 'profile_image_path')) {
                $table->dropColumn('profile_image_path');
            }
            if (Schema::hasColumn('business_listings', 'banner_path')) {
                $table->dropColumn('banner_path');
            }
        });
    }
};
