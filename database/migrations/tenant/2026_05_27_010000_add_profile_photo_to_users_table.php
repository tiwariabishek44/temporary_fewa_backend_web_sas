<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            if (! Schema::hasColumn('users', 'profile_photo_path')) {
                $table->string('profile_photo_path')->nullable()->after('profile_banner_file_id');
            }

            if (! Schema::hasColumn('users', 'profile_photo_file_id')) {
                $table->foreignId('profile_photo_file_id')
                    ->nullable()
                    ->after('profile_photo_path')
                    ->constrained('files')
                    ->nullOnDelete();
            }
        });

        // No backfill from members.profile_photo_file_id. Members keep their
        // own row on the members table (consumed by ID cards, member directory,
        // chat, admin UI). The user-level columns only carry the avatar for
        // registered users without a Member row.
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            if (Schema::hasColumn('users', 'profile_photo_file_id')) {
                $table->dropConstrainedForeignId('profile_photo_file_id');
            }

            if (Schema::hasColumn('users', 'profile_photo_path')) {
                $table->dropColumn('profile_photo_path');
            }
        });
    }
};
