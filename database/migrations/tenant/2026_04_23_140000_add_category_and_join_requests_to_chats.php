<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Two discovery + moderation improvements (Audit A8):
 *
 *   - `chats.category` — free-form string bucket so the discover endpoint
 *     can filter / group open groups. Indexed for the category filter.
 *   - `chat_join_requests` — join-request queue for private groups. User
 *     asks to join; owner/admin approves or declines. Status lifecycle:
 *     pending → approved | declined. Unique (chat_id, user_id) constraint
 *     keeps one live request per user per chat.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('chats', function (Blueprint $table): void {
            if (! Schema::hasColumn('chats', 'category')) {
                $table->string('category', 64)
                    ->nullable()
                    ->after('description')
                    ->index('chat_category_idx');
            }
        });

        if (! Schema::hasTable('chat_join_requests')) {
            Schema::create('chat_join_requests', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('chat_id')
                    ->constrained('chats')
                    ->cascadeOnDelete();
                $table->foreignId('user_id')
                    ->constrained('users')
                    ->cascadeOnDelete();
                $table->string('status', 16)
                    ->default('pending')
                    ->comment('pending | approved | declined');
                $table->text('message')->nullable();
                $table->foreignId('reviewed_by_user_id')
                    ->nullable()
                    ->constrained('users')
                    ->nullOnDelete();
                $table->timestamp('reviewed_at')->nullable();
                $table->timestamps();

                // Only one live request per user per chat at a time.
                // Approve/decline replaces the status on the existing row;
                // a user can re-apply after declining by updating the row.
                $table->unique(['chat_id', 'user_id'], 'join_request_unique');
                $table->index(['chat_id', 'status'], 'join_request_queue_idx');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('chat_join_requests');
        Schema::table('chats', function (Blueprint $table): void {
            if (Schema::hasColumn('chats', 'category')) {
                $table->dropIndex('chat_category_idx');
                $table->dropColumn('category');
            }
        });
    }
};
