<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * GPS-only business listings: a member may register a listing using only GPS
 * coordinates, without selecting the province/district/local_level hierarchy.
 *
 * The API FormRequest already treats these three columns as optional/nullable
 * (StoreMyBusinessListingRequest), but the schema kept them NOT NULL — so a
 * GPS-only INSERT passed validation and then 500'd at the DB
 * (SQLSTATE 23000: Column 'province_id' cannot be null,
 * ListingService::submit). This migration completes that relaxation by making
 * province_id / district_id / local_level_id nullable.
 *
 * All three are constrained foreign keys, so each FK must be dropped before the
 * column can be altered to nullable, then re-added with the same default
 * RESTRICT-on-delete behaviour — a NULL is permitted, but a present value must
 * still reference an existing row.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Drop the three location FKs so the columns can be altered.
        Schema::table('business_listings', function (Blueprint $table) {
            $table->dropForeign(['province_id']);
            $table->dropForeign(['district_id']);
            $table->dropForeign(['local_level_id']);
        });

        // Make the columns nullable (preserving unsignedBigInteger via foreignId).
        Schema::table('business_listings', function (Blueprint $table) {
            $table->foreignId('province_id')->nullable()->change();
            $table->foreignId('district_id')->nullable()->change();
            $table->foreignId('local_level_id')->nullable()->change();
        });

        // Re-add the FKs with the same default RESTRICT-on-delete behaviour the
        // original create migration used (foreignId()->constrained()).
        Schema::table('business_listings', function (Blueprint $table) {
            $table->foreign('province_id')->references('id')->on('provinces');
            $table->foreign('district_id')->references('id')->on('districts');
            $table->foreign('local_level_id')->references('id')->on('local_levels');
        });
    }

    public function down(): void
    {
        // Rollback restores NOT NULL. Any GPS-only listings carry NULL location
        // FKs with no valid default to backfill, so they must be discarded
        // before the constraints can be re-added.
        // NOTE: this rollback is DESTRUCTIVE — it deletes listings created
        // without a complete province/district/local_level. Fully-located
        // listings are untouched.
        DB::table('business_listings')
            ->where(function ($q) {
                $q->whereNull('province_id')
                    ->orWhereNull('district_id')
                    ->orWhereNull('local_level_id');
            })
            ->delete();

        Schema::table('business_listings', function (Blueprint $table) {
            $table->dropForeign(['province_id']);
            $table->dropForeign(['district_id']);
            $table->dropForeign(['local_level_id']);
        });

        Schema::table('business_listings', function (Blueprint $table) {
            $table->foreignId('province_id')->nullable(false)->change();
            $table->foreignId('district_id')->nullable(false)->change();
            $table->foreignId('local_level_id')->nullable(false)->change();
        });

        Schema::table('business_listings', function (Blueprint $table) {
            $table->foreign('province_id')->references('id')->on('provinces');
            $table->foreign('district_id')->references('id')->on('districts');
            $table->foreign('local_level_id')->references('id')->on('local_levels');
        });
    }
};
