<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * AC-UGC-2 (Apple Guideline 1.2 — report content). Extends the originally
 * message-only `chat_message_reports` table so it can ALSO hold a user-level
 * report (report the person, not one message):
 *
 *   - `reported_user_id` (nullable FK users) — the reported user for a
 *     user-scoped report; null for a message-scoped report.
 *   - `chat_message_id` becomes nullable — a user-level report references no
 *     single message.
 *   - `chat_id` becomes nullable — a user-level report may not originate from a
 *     specific chat thread.
 *
 * Invariant (enforced in the request/service, not the DB): exactly one of
 * `chat_message_id` / `reported_user_id` is present.
 *
 * The original `unique(chat_message_id, reporter_user_id)` index is dropped:
 * once chat_message_id is nullable, many user-level reports (all NULL
 * chat_message_id) by one reporter would collide on it. Idempotency for both
 * report kinds is enforced at the service layer (firstOrCreate).
 *
 * Constrained FK columns must have their FK dropped before the column can be
 * altered to nullable, then re-added (see the medicines draft-fields migration
 * for the same MySQL constraint), so a NULL is permitted but a present value
 * still references an existing row.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('chat_message_reports')) {
            return;
        }

        // Drop the FKs FIRST: the chat_message_id FK leans on the
        // report_unique_per_user composite index, so the index cannot be dropped
        // while the constraint still references it (MySQL errno 1553).
        Schema::table('chat_message_reports', function (Blueprint $table): void {
            $table->dropForeign(['chat_id']);
            $table->dropForeign(['chat_message_id']);
        });

        // Now drop the message+reporter unique index — incompatible with nullable
        // chat_message_id on user-level reports. Idempotency moves to the service.
        Schema::table('chat_message_reports', function (Blueprint $table): void {
            $table->dropUnique('report_unique_per_user');
        });

        Schema::table('chat_message_reports', function (Blueprint $table): void {
            $table->foreignId('chat_id')->nullable()->change();
            $table->foreignId('chat_message_id')->nullable()->change();
        });

        // Re-add the FKs (cascade-on-delete preserved from the original schema).
        Schema::table('chat_message_reports', function (Blueprint $table): void {
            $table->foreign('chat_id')->references('id')->on('chats')->cascadeOnDelete();
            $table->foreign('chat_message_id')->references('id')->on('chat_messages')->cascadeOnDelete();
        });

        if (! Schema::hasColumn('chat_message_reports', 'reported_user_id')) {
            Schema::table('chat_message_reports', function (Blueprint $table): void {
                $table->foreignId('reported_user_id')
                    ->nullable()
                    ->after('chat_message_id')
                    ->constrained('users')
                    ->nullOnDelete();
                // Fast lookup + service-level idempotency probe for a reporter's
                // pending user-level report.
                $table->index(['reporter_user_id', 'reported_user_id'], 'report_user_idx');
            });
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('chat_message_reports')) {
            return;
        }

        if (Schema::hasColumn('chat_message_reports', 'reported_user_id')) {
            Schema::table('chat_message_reports', function (Blueprint $table): void {
                $table->dropIndex('report_user_idx');
                $table->dropConstrainedForeignId('reported_user_id');
            });
        }

        // Restore NOT NULL on the FK columns + the original unique index. Rows
        // carrying NULL chat_id/chat_message_id (user-level reports) block this,
        // so discard them first — acceptable for a reversible dev migration.
        \Illuminate\Support\Facades\DB::table('chat_message_reports')
            ->where(function ($q): void {
                $q->whereNull('chat_id')->orWhereNull('chat_message_id');
            })
            ->delete();

        Schema::table('chat_message_reports', function (Blueprint $table): void {
            $table->dropForeign(['chat_id']);
            $table->dropForeign(['chat_message_id']);
        });

        Schema::table('chat_message_reports', function (Blueprint $table): void {
            $table->foreignId('chat_id')->nullable(false)->change();
            $table->foreignId('chat_message_id')->nullable(false)->change();
        });

        Schema::table('chat_message_reports', function (Blueprint $table): void {
            $table->foreign('chat_id')->references('id')->on('chats')->cascadeOnDelete();
            $table->foreign('chat_message_id')->references('id')->on('chat_messages')->cascadeOnDelete();
            $table->unique(['chat_message_id', 'reporter_user_id'], 'report_unique_per_user');
        });
    }
};
