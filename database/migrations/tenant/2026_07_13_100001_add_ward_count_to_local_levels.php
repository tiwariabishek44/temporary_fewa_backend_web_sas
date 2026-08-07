<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The ward tier — the level of a Nepali address that had no home until now.
 *
 * Wards are NUMBERED 1..N per local level, not named. The existing `areas`
 * table (commented "wards, toles, etc.") is free-text-NAMED and entirely
 * unwired — no API, no validation, no renderer, no seeder — so it is a false
 * friend and is left untouched.
 *
 * NULLABLE by design: when a local level's ward count is unknown, the address
 * picker falls back to a bounded number input (min 1, max 35 — Kathmandu
 * Metropolitan City has 32, the national maximum is comfortably under 35).
 * That means ward ships today without first running a ward-count seeding
 * project across 753 local levels, and backfilling `ward_count` later upgrades
 * the UI from "number input" to "dropdown" for free, with no code change.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('local_levels', function (Blueprint $table) {
            $table->unsignedTinyInteger('ward_count')
                ->nullable()
                ->after('type')
                ->comment('Number of wards (1..N) in this local level. NULL = unknown; the UI then uses a bounded number input.');
        });
    }

    public function down(): void
    {
        Schema::table('local_levels', function (Blueprint $table) {
            $table->dropColumn('ward_count');
        });
    }
};
