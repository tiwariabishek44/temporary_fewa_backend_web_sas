<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Drops the vestigial `loans.repayment_frequency` enum('monthly') column.
 *
 * It was superseded by `loan_repayment_frequency_id` + `interval_unit` +
 * `interval_count` (added 2026_05_28_120200). The legacy column could only ever
 * hold 'monthly' and was never read for logic — the API resource sources the
 * cadence from the frequency relation — so it was a write-only, always-'monthly'
 * field that mislabelled non-monthly loans.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('loans', 'repayment_frequency')) {
            Schema::table('loans', function (Blueprint $table): void {
                $table->dropColumn('repayment_frequency');
            });
        }
    }

    public function down(): void
    {
        if (! Schema::hasColumn('loans', 'repayment_frequency')) {
            Schema::table('loans', function (Blueprint $table): void {
                $table->enum('repayment_frequency', ['monthly'])
                    ->default('monthly')
                    ->after('duration_months');
            });
        }
    }
};
