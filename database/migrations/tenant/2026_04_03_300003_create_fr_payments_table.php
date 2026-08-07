<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('fr_payments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('fr_donation_id')->constrained('fr_donations')->cascadeOnDelete();
            $table->foreignId('payment_method_id')->nullable()->constrained('payment_methods')->nullOnDelete();
            $table->foreignId('payment_method_account_id')->nullable()->constrained('payment_method_accounts')->nullOnDelete();
            $table->string('method', 30)->default('manual_slip');
            $table->string('source', 30)->default('manual_slip');
            $table->decimal('amount_npr', 10, 2);
            $table->enum('status', ['pending_review', 'succeeded', 'failed', 'reversed'])->default('pending_review');
            $table->string('review_channel', 30)->nullable();
            $table->string('txn_ref', 100)->nullable();
            $table->string('slip_path', 500)->nullable();
            $table->foreignId('slip_file_id')->nullable()->constrained('files')->nullOnDelete();
            $table->string('slip_original_name', 255)->nullable();
            $table->string('slip_mime', 100)->nullable();
            $table->unsignedBigInteger('slip_size')->nullable();
            $table->foreignId('submitted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('submitted_at')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('admin_users')->nullOnDelete();
            $table->dateTime('reviewed_at')->nullable();
            $table->text('review_notes')->nullable();
            $table->timestamps();

            $table->index(['fr_donation_id', 'status']);
            $table->index(['status', 'submitted_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('fr_payments');
    }
};
