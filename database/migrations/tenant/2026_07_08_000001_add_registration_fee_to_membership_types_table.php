<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Split the single membership price into two per-type fees:
 *
 *   - default_renewal_charge  → the RENEWAL fee (every term after the first).
 *   - registration_fee (NEW)  → the amount a brand-new member pays for their
 *                               first term. It REPLACES (does not stack on) the
 *                               first renewal fee.
 *
 * Backfill sets registration_fee = default_renewal_charge for every existing
 * row so current types keep charging the same amount on a new join. New rows
 * created without an explicit registration_fee fall back to
 * default_renewal_charge at read time (MembershipType::registrationFee()).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('membership_types', function (Blueprint $table): void {
            if (! Schema::hasColumn('membership_types', 'registration_fee')) {
                $table->decimal('registration_fee', 12, 2)
                    ->nullable()
                    ->after('default_renewal_charge');
            }
        });

        // Backfill: mirror the existing renewal charge onto the new column so no
        // current membership type silently changes its new-join price. Only rows
        // where the column is still NULL are touched (idempotent re-run safe).
        if (Schema::hasColumn('membership_types', 'registration_fee')) {
            DB::table('membership_types')
                ->whereNull('registration_fee')
                ->update(['registration_fee' => DB::raw('default_renewal_charge')]);
        }
    }

    public function down(): void
    {
        Schema::table('membership_types', function (Blueprint $table): void {
            if (Schema::hasColumn('membership_types', 'registration_fee')) {
                $table->dropColumn('registration_fee');
            }
        });
    }
};
