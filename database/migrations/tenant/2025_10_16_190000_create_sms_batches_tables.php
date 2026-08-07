<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sms_batches', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('created_by')->nullable()->constrained('admin_users')->nullOnDelete();
            $table->text('message_template');
            $table->json('filters_snapshot')->nullable();
            $table->json('manual_recipient_ids')->nullable();
            $table->string('status', 20)->default('draft')->index();
            $table->unsignedInteger('total_recipients')->default(0);
            $table->unsignedInteger('sent_count')->default(0);
            $table->unsignedInteger('failed_count')->default(0);
            $table->unsignedInteger('skipped_count')->default(0);
            $table->dateTime('queued_at')->nullable();
            $table->dateTime('dispatched_at')->nullable();
            $table->dateTime('completed_at')->nullable();
            $table->timestamps();

            $table->index(['created_by', 'created_at']);
        });

        Schema::create('sms_batch_recipients', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('sms_batch_id')->constrained('sms_batches')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->char('phone', 10);
            $table->string('name_snapshot')->nullable();
            $table->text('message_body');
            $table->string('status', 20)->default('pending')->index();
            $table->text('error_message')->nullable();
            $table->dateTime('queued_at')->nullable();
            $table->dateTime('sent_at')->nullable();
            $table->timestamps();

            $table->unique(['sms_batch_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sms_batch_recipients');
        Schema::dropIfExists('sms_batches');
    }
};
