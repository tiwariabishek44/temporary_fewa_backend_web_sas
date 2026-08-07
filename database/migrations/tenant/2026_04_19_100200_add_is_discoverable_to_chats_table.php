<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('chats') || Schema::hasColumn('chats', 'is_discoverable')) {
            return;
        }

        Schema::table('chats', function (Blueprint $table): void {
            $table->boolean('is_discoverable')->default(true)->after('is_active');
            $table->index(['type', 'is_active', 'is_discoverable'], 'chats_discoverable_idx');
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('chats') || ! Schema::hasColumn('chats', 'is_discoverable')) {
            return;
        }

        Schema::table('chats', function (Blueprint $table): void {
            $table->dropIndex('chats_discoverable_idx');
            $table->dropColumn('is_discoverable');
        });
    }
};
