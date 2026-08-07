<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('accounting_transactions')) {
            return;
        }

        Schema::create('accounting_transactions', function (Blueprint $table): void {
            $table->id();
            // Mirror of category.type — denormalised for index speed.
            $table->enum('type', ['income', 'expense']);
            $table->foreignId('category_id')
                ->constrained('accounting_categories')
                ->restrictOnDelete();
            // Always positive — sign implied by `type`.
            $table->decimal('amount_npr', 12, 2);
            // Date the money actually moved (not when the row was entered).
            $table->date('occurred_on');
            $table->string('reference_no', 50)->nullable();
            $table->string('payee_or_payer', 150)->nullable();
            $table->foreignId('payment_method_id')
                ->nullable()
                ->constrained('payment_methods')
                ->nullOnDelete();
            $table->text('description')->nullable();
            $table->text('description_ne')->nullable();
            $table->foreignId('receipt_file_id')
                ->nullable()
                ->constrained('files')
                ->nullOnDelete();
            // 'manual' = staff-entered; 'membership_payment' = mirrored from Payment.
            $table->enum('source', ['manual', 'membership_payment'])->default('manual');
            $table->foreignId('source_payment_id')
                ->nullable()
                ->constrained('payments')
                ->cascadeOnDelete();
            $table->foreignId('recorded_by_admin_user_id')
                ->nullable()
                ->constrained('admin_users')
                ->nullOnDelete();
            // Soft-void; hard-delete blocked.
            $table->timestamp('voided_at')->nullable();
            $table->string('void_reason', 255)->nullable();
            $table->timestamps();

            $table->index(['type', 'occurred_on'], 'acc_tx_type_date_idx');
            $table->index(['category_id', 'occurred_on'], 'acc_tx_cat_date_idx');
            // MySQL allows multiple NULLs in unique indexes, so this enforces
            // "a Payment can mirror only once" while leaving manual rows free.
            $table->unique(['source', 'source_payment_id'], 'acc_tx_source_payment_uniq');
            $table->index('voided_at', 'acc_tx_voided_idx');
            $table->index('occurred_on', 'acc_tx_occurred_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('accounting_transactions');
    }
};
