<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('chats', function (Blueprint $table): void {
            if (! Schema::hasColumn('chats', 'invite_code')) {
                $table->string('invite_code', 32)->nullable()->unique()->after('description');
            }
            if (! Schema::hasColumn('chats', 'visibility')) {
                $table->enum('visibility', ['private', 'open'])
                    ->default('private')
                    ->after('invite_code')
                    ->comment('Group visibility for discovery. DMs always private.');
                $table->index(['visibility', 'is_active']);
            }
        });
    }

    public function down(): void
    {
        Schema::table('chats', function (Blueprint $table): void {
            if (Schema::hasColumn('chats', 'visibility')) {
                $table->dropIndex(['visibility', 'is_active']);
                $table->dropColumn('visibility');
            }
            if (Schema::hasColumn('chats', 'invite_code')) {
                $table->dropUnique(['invite_code']);
                $table->dropColumn('invite_code');
            }
        });
    }
};
