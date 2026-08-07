<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('invoice_id')->constrained()->cascadeOnDelete();
            $table->foreignId('payment_method_id')->constrained()->cascadeOnDelete();
            $table->enum('method', ['manual_slip', 'gateway']);
            $table->decimal('amount_npr', 12, 2);
            $table->enum('status', ['pending_review', 'succeeded', 'failed', 'reversed'])->default('pending_review')->index();
            $table->string('txn_ref')->nullable()->index();
            $table->string('slip_path')->nullable();
            $table->string('slip_original_name')->nullable();
            $table->string('slip_mime')->nullable();
            $table->unsignedBigInteger('slip_size')->nullable();
            $table->foreignId('submitted_by')->constrained('users')->cascadeOnDelete();
            $table->timestamp('submitted_at')->nullable()->index();
            $table->foreignId('reviewed_by')->nullable()->constrained('admin_users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->text('review_notes')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('payments');
    }
};
