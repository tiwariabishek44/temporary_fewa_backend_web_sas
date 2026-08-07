<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Chat-scoped ban / ejection of an abusive user (AC-UGC-6 — Apple Guideline 1.2
 * moderation-SLA tooling). A moderator can eject a user from the UGC (chat)
 * surface so a report can be actioned within an SLA.
 *
 * This is a CHAT-SCOPED ban, NOT a full login disable: a banned user may still
 * use the rest of the app, but the EnsureNotChatBanned middleware blocks every
 * chat-USE route (list / show / send / create / read / unread-count) with
 * `403 CHAT_ACCESS_BANNED`, so a banned user cannot send or read chat and thus
 * cannot trigger any outgoing push.
 *
 * chat_banned_at           — when the ban was applied. Null = not banned.
 * chat_banned_by_admin_id  — the banning admin (nullOnDelete to keep the marker
 *                            even if that admin account is later removed).
 * chat_ban_reason          — optional moderator note for the ban.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->timestamp('chat_banned_at')->nullable()->after('chat_eula_accepted_at');
            $table->foreignId('chat_banned_by_admin_id')->nullable()->after('chat_banned_at')
                ->constrained('admin_users')->nullOnDelete();
            $table->string('chat_ban_reason')->nullable()->after('chat_banned_by_admin_id');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('chat_banned_by_admin_id');
            $table->dropColumn(['chat_banned_at', 'chat_ban_reason']);
        });
    }
};
