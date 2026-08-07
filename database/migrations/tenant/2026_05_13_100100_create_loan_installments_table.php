<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('loan_installments')) {
            Schema::create('loan_installments', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('loan_id')->constrained()->cascadeOnDelete();
                $table->unsignedSmallInteger('installment_number');
                $table->date('due_date');
                $table->decimal('opening_balance', 14, 2);
                $table->decimal('installment_amount', 14, 2);
                $table->decimal('principal_amount', 14, 2);
                $table->decimal('interest_amount', 14, 2);
                $table->decimal('paid_amount', 14, 2)->default(0);
                $table->decimal('remaining_amount', 14, 2);
                $table->decimal('closing_balance', 14, 2);
                $table->enum('status', ['upcoming', 'due', 'partially_paid', 'paid', 'overdue'])->default('upcoming')->index();
                $table->timestamp('paid_at')->nullable();
                $table->timestamps();

                $table->index('loan_id');
                $table->index('due_date');
                $table->index(['loan_id', 'status'], 'loan_installments_loan_status_index');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('loan_installments');
    }
};
