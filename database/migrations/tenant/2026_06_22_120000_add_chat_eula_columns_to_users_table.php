<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Chat zero-tolerance EULA acceptance (AC-UGC-4 — Apple Guideline 1.2 UGC).
 *
 * Before a user may use chat they must accept a versioned "no objectionable
 * content / no abuse" EULA. Acceptance is recorded per-user WITH the version
 * accepted, so when the required version (config('chat.eula.current_version'))
 * is bumped the prior acceptance becomes stale and the user must re-accept.
 *
 * chat_eula_version     — the EULA version the user accepted. Null = never
 *                         accepted. A value < the current required version is
 *                         treated as "not accepted" by the chat-use gate.
 * chat_eula_accepted_at — when the (current) acceptance was recorded. Null when
 *                         never accepted. Kept for audit / compliance evidence.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->unsignedInteger('chat_eula_version')->nullable()->after('push_notifications_chat_enabled');
            $table->timestamp('chat_eula_accepted_at')->nullable()->after('chat_eula_version');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['chat_eula_version', 'chat_eula_accepted_at']);
        });
    }
};
