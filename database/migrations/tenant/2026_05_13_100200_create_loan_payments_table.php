<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('loan_payments')) {
            Schema::create('loan_payments', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('loan_id')->constrained()->cascadeOnDelete();
                $table->foreignId('loan_installment_id')->nullable()->constrained()->nullOnDelete();
                $table->foreignId('member_id')->constrained()->cascadeOnDelete();
                $table->decimal('amount', 14, 2);
                $table->date('payment_date');
                $table->enum('payment_method', ['cash', 'bank_deposit', 'cheque', 'digital_wallet', 'other']);
                $table->string('receipt_number')->nullable();
                $table->string('reference_number')->nullable();
                $table->text('notes')->nullable();
                $table->foreignId('recorded_by_admin_id')->nullable()->constrained('admin_users')->nullOnDelete();
                $table->timestamps();

                $table->index('loan_id');
                $table->index('member_id');
                $table->index('payment_date');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('loan_payments');
    }
};
