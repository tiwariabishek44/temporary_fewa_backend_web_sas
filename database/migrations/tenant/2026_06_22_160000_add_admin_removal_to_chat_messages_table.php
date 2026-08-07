<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Admin moderation removal of a chat message (AC-UGC-6 — Apple Guideline 1.2
 * moderation-SLA tooling). Lets a moderator REMOVE an objectionable message so
 * it can be actioned within an SLA, separately from the user-facing soft delete
 * (`deleted_at`) already on the table.
 *
 * A removed message is NOT hard-deleted — the row is kept so thread continuity
 * holds for the other participants and so the removal is auditable — but it is
 * REDACTED in the API (body becomes a localized tombstone, attachment nulled)
 * and excluded from unread counts.
 *
 * removed_at           — when the moderator removed the message. Null = visible.
 * removed_by_admin_id  — the moderating admin (nullOnDelete to keep the audit
 *                        marker even if the admin account is later removed).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('chat_messages', function (Blueprint $table): void {
            $table->timestamp('removed_at')->nullable()->after('product_listing_id');
            $table->foreignId('removed_by_admin_id')->nullable()->after('removed_at')
                ->constrained('admin_users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('chat_messages', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('removed_by_admin_id');
            $table->dropColumn('removed_at');
        });
    }
};
