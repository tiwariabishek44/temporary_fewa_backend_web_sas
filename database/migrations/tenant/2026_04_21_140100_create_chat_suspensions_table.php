<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('chat_suspensions')) {
            return;
        }

        Schema::create('chat_suspensions', function (Blueprint $table): void {
            $table->id();

            $table->foreignId('user_id')
                ->constrained('users')
                ->cascadeOnDelete()
                ->comment('The suspended user.');

            $table->foreignId('chat_id')
                ->nullable()
                ->constrained('chats')
                ->cascadeOnDelete()
                ->comment('Group scope for kick/mute. Null = org-wide ban across all chats.');

            $table->enum('kind', ['kick', 'mute', 'ban'])
                ->comment('kick = removed from a group; mute = can read but not send in a group; ban = no chat access anywhere.');

            $table->foreignId('actor_admin_id')
                ->constrained('admin_users')
                ->cascadeOnDelete()
                ->comment('Admin who issued the suspension.');

            $table->text('reason')->nullable();

            $table->timestamp('expires_at')
                ->nullable()
                ->comment('Null = permanent until revoked; otherwise auto-expires at this timestamp.');

            $table->timestamp('revoked_at')->nullable();

            $table->foreignId('revoked_by_admin_id')
                ->nullable()
                ->constrained('admin_users')
                ->nullOnDelete();

            $table->timestamps();

            $table->index(['user_id', 'revoked_at', 'expires_at'], 'chat_suspensions_active_idx');
            $table->index(['chat_id', 'kind', 'revoked_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('chat_suspensions');
    }
};
