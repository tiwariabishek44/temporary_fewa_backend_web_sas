<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('chats', function (Blueprint $table): void {
            if (! Schema::hasColumn('chats', 'origin')) {
                $table->enum('origin', ['head_office', 'branch'])
                    ->nullable()
                    ->after('visibility')
                    ->comment('Group tier. head_office = org-wide master group; branch = scoped to one sub-org. Null for DMs or legacy rows.');
                $table->index(['origin', 'is_active']);
            }

            if (! Schema::hasColumn('chats', 'write_mode')) {
                $table->enum('write_mode', ['broadcast', 'discussion'])
                    ->nullable()
                    ->after('origin')
                    ->comment('Who may post. broadcast = only creator tier admins; discussion = all participants. Null for DMs.');
            }
        });
    }

    public function down(): void
    {
        Schema::table('chats', function (Blueprint $table): void {
            if (Schema::hasColumn('chats', 'write_mode')) {
                $table->dropColumn('write_mode');
            }
            if (Schema::hasColumn('chats', 'origin')) {
                $table->dropIndex(['origin', 'is_active']);
                $table->dropColumn('origin');
            }
        });
    }
};
