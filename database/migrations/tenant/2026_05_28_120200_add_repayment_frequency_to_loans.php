<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('loans')) {
            return;
        }

        Schema::table('loans', function (Blueprint $table): void {
            if (! Schema::hasColumn('loans', 'loan_repayment_frequency_id')) {
                $table->foreignId('loan_repayment_frequency_id')
                    ->nullable()
                    ->after('repayment_frequency')
                    ->constrained('loan_repayment_frequencies')
                    ->nullOnDelete();
            }
            if (! Schema::hasColumn('loans', 'interval_unit')) {
                $table->enum('interval_unit', ['days', 'weeks', 'months'])
                    ->nullable()
                    ->after('loan_repayment_frequency_id');
            }
            if (! Schema::hasColumn('loans', 'interval_count')) {
                $table->unsignedSmallInteger('interval_count')
                    ->nullable()
                    ->after('interval_unit');
            }
        });

        // Seed the default Monthly frequency if missing, then backfill existing loans.
        if (Schema::hasTable('loan_repayment_frequencies')) {
            $monthlyId = DB::table('loan_repayment_frequencies')
                ->where('interval_unit', 'months')
                ->where('interval_count', 1)
                ->value('id');

            if ($monthlyId === null) {
                $monthlyId = DB::table('loan_repayment_frequencies')->insertGetId([
                    'name' => 'Monthly',
                    'interval_unit' => 'months',
                    'interval_count' => 1,
                    'is_active' => true,
                    'sort_order' => 10,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            DB::table('loans')
                ->whereNull('loan_repayment_frequency_id')
                ->update([
                    'loan_repayment_frequency_id' => $monthlyId,
                    'interval_unit' => 'months',
                    'interval_count' => 1,
                ]);
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('loans')) {
            return;
        }

        Schema::table('loans', function (Blueprint $table): void {
            if (Schema::hasColumn('loans', 'loan_repayment_frequency_id')) {
                $table->dropConstrainedForeignId('loan_repayment_frequency_id');
            }
            if (Schema::hasColumn('loans', 'interval_unit')) {
                $table->dropColumn('interval_unit');
            }
            if (Schema::hasColumn('loans', 'interval_count')) {
                $table->dropColumn('interval_count');
            }
        });
    }
};
