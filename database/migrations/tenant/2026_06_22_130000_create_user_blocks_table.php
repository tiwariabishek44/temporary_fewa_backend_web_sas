<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * User-to-user blocking (AC-UGC-3 — Apple Guideline 1.2 UGC requirement).
 *
 * A row means `blocker_user_id` has blocked `blocked_user_id`. The block is
 * enforced bidirectionally in the chat layer (neither party's messages are
 * delivered to the other, and DMs cannot be sent/continued), but the row
 * itself is directional so block/unblock + the "users I blocked" listing are
 * unambiguous.
 *
 * UNIQUE(blocker_user_id, blocked_user_id) makes block() idempotent at the DB
 * level. Both FKs cascade on user deletion so a removed account leaves no
 * dangling block rows.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('user_blocks', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('blocker_user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('blocked_user_id')->constrained('users')->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['blocker_user_id', 'blocked_user_id'], 'user_blocks_pair_unique');
            // Reverse-direction lookups (blockedByUserIds / isBlockedBetween).
            $table->index('blocked_user_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_blocks');
    }
};
