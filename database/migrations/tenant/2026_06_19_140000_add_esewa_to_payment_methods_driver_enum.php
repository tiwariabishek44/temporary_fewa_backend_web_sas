<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Adds 'esewa' to the payment_methods.driver enum. The original column was
     * defined as ENUM('manual_slip','gateway') NOT NULL with no default, but the
     * PaymentMethod model (DRIVER_ESEWA) and the eSewa controllers query/create
     * rows with driver = 'esewa', which the original enum rejected. This widens
     * the enum to allow eSewa payment methods to be created at all.
     */
    public function up(): void
    {
        DB::statement("ALTER TABLE payment_methods MODIFY COLUMN driver ENUM('manual_slip','gateway','esewa') NOT NULL");
    }

    /**
     * Reverse the migrations.
     *
     * Revert any existing 'esewa' rows to 'gateway' before narrowing the enum,
     * otherwise the column change would fail (or truncate) on out-of-range data.
     */
    public function down(): void
    {
        DB::table('payment_methods')->where('driver', 'esewa')->update(['driver' => 'gateway']);

        DB::statement("ALTER TABLE payment_methods MODIFY COLUMN driver ENUM('manual_slip','gateway') NOT NULL");
    }
};
