<?php

namespace Database\Seeders;

use App\Models\LoanRepaymentFrequency;
use Illuminate\Database\Seeder;

/**
 * Seeds the default Monthly frequency. Other frequencies are admin-created
 * through the CRUD page. Safe to re-run (idempotent via updateOrCreate on the
 * unit+count pair).
 */
class LoanRepaymentFrequencySeeder extends Seeder
{
    public function run(): void
    {
        LoanRepaymentFrequency::query()->updateOrCreate(
            ['interval_unit' => LoanRepaymentFrequency::UNIT_MONTHS, 'interval_count' => 1],
            ['name' => 'Monthly', 'is_active' => true, 'sort_order' => 10],
        );
    }
}
