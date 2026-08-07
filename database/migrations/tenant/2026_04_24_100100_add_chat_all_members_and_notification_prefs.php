<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('chats', function (Blueprint $table) {
            $table->boolean('is_all_members')->default(false)->after('is_discoverable');
            $table->index('is_all_members');
        });

        Schema::table('users', function (Blueprint $table) {
            $table->boolean('push_notifications_chat_enabled')->default(true)->after('avatar_url');
        });
    }

    public function down(): void
    {
        Schema::table('chats', function (Blueprint $table) {
            $table->dropIndex(['is_all_members']);
            $table->dropColumn('is_all_members');
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('push_notifications_chat_enabled');
        });
    }
};
