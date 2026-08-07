<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('loans')) {
            Schema::create('loans', function (Blueprint $table): void {
                $table->id();
                $table->string('loan_number')->unique();
                $table->foreignId('member_id')->constrained()->cascadeOnDelete();
                $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
                $table->decimal('principal_amount', 14, 2);
                $table->decimal('annual_interest_rate', 7, 4);
                $table->unsignedSmallInteger('duration_months');
                $table->enum('repayment_frequency', ['monthly'])->default('monthly');
                $table->decimal('installment_amount', 14, 2);
                $table->decimal('total_interest_amount', 14, 2);
                $table->decimal('total_payable_amount', 14, 2);
                $table->decimal('total_paid_amount', 14, 2)->default(0);
                $table->decimal('outstanding_balance', 14, 2);
                $table->date('disbursement_date');
                $table->date('first_due_date');
                $table->date('last_due_date')->nullable();
                $table->string('purpose')->nullable();
                $table->enum('status', ['draft', 'active', 'overdue', 'completed', 'cancelled'])->default('active')->index();
                $table->text('notes')->nullable();
                $table->foreignId('created_by_admin_id')->nullable()->constrained('admin_users')->nullOnDelete();
                $table->timestamp('completed_at')->nullable();
                $table->timestamp('cancelled_at')->nullable();
                $table->timestamps();
                $table->softDeletes();

                $table->index('member_id');
                $table->index(['member_id', 'status'], 'loans_member_status_index');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('loans');
    }
};
