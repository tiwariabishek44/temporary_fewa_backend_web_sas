<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Chat message reports — a user-triggered moderation queue.
 *
 * A user long-presses a message and submits a report with a reason. Admins
 * review the queue via the chat dashboard, optionally deleting the message
 * and/or muting/banning the sender through the existing suspension path.
 *
 * One row per (reporter, message) pair — a unique index prevents the same
 * user from piling on multiple reports for one message. A stored `status`
 * column tracks the moderation outcome.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('chat_message_reports')) {
            return;
        }

        Schema::create('chat_message_reports', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('chat_id')
                ->constrained('chats')
                ->cascadeOnDelete();
            $table->foreignId('chat_message_id')
                ->constrained('chat_messages')
                ->cascadeOnDelete();
            $table->foreignId('reporter_user_id')
                ->constrained('users')
                ->cascadeOnDelete();
            $table->string('reason', 500);
            $table->string('status', 32)
                ->default('pending')
                ->comment('pending | reviewed | actioned | dismissed');
            $table->foreignId('reviewed_by_admin_id')
                ->nullable()
                ->constrained('admin_users')
                ->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->text('admin_note')->nullable();
            $table->timestamps();

            // One user cannot spam the same message with duplicate reports.
            $table->unique(['chat_message_id', 'reporter_user_id'], 'report_unique_per_user');
            // Fast lookup for the pending-queue admin page.
            $table->index(['status', 'created_at'], 'report_status_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('chat_message_reports');
    }
};
