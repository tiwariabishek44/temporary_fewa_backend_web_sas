<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Adds the real province → district → local-level FK triple to professionals,
     * mirroring the members/membership_requests location columns
     * (2026_04_03_100000_add_location_foreign_keys_to_membership_requests_and_members).
     *
     * All three are nullable so existing rows (which only have free-text
     * city/district) remain valid; the free-text columns are intentionally
     * KEPT as a non-destructive fallback. nullOnDelete keeps a professional row
     * intact if a reference-data location is ever removed.
     */
    public function up(): void
    {
        Schema::table('professionals', function (Blueprint $table) {
            // Placed after the existing free-text `district` column to keep the
            // location columns grouped together in the schema.
            $table->foreignId('province_id')->nullable()->after('district')->constrained('provinces')->nullOnDelete();
            $table->foreignId('district_id')->nullable()->after('province_id')->constrained('districts')->nullOnDelete();
            $table->foreignId('local_level_id')->nullable()->after('district_id')->constrained('local_levels')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('professionals', function (Blueprint $table) {
            $table->dropConstrainedForeignId('province_id');
            $table->dropConstrainedForeignId('district_id');
            $table->dropConstrainedForeignId('local_level_id');
        });
    }
};
