<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('loan_repayment_frequencies')) {
            Schema::create('loan_repayment_frequencies', function (Blueprint $table): void {
                $table->id();
                $table->string('name', 120);                                             // "Monthly", "Every 45 days"
                $table->enum('interval_unit', ['days', 'weeks', 'months']);
                $table->unsignedSmallInteger('interval_count')->default(1);              // e.g. 1 month, 45 days
                $table->boolean('is_active')->default(true)->index();
                $table->unsignedSmallInteger('sort_order')->default(100);
                $table->timestamps();
                $table->softDeletes();

                $table->unique(['interval_unit', 'interval_count'], 'loan_freq_unit_count_unique');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('loan_repayment_frequencies');
    }
};
