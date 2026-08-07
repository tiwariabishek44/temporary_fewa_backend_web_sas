<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('members', function (Blueprint $table): void {
            if (! Schema::hasColumn('members', 'profile_banner_path')) {
                $table->string('profile_banner_path')->nullable()->after('profile_photo_path');
            }

            if (! Schema::hasColumn('members', 'profile_banner_file_id')) {
                $table->foreignId('profile_banner_file_id')
                    ->nullable()
                    ->after('profile_photo_file_id')
                    ->constrained('files')
                    ->nullOnDelete();
            }
        });
    }

    public function down(): void
    {
        Schema::table('members', function (Blueprint $table): void {
            if (Schema::hasColumn('members', 'profile_banner_file_id')) {
                $table->dropConstrainedForeignId('profile_banner_file_id');
            }

            if (Schema::hasColumn('members', 'profile_banner_path')) {
                $table->dropColumn('profile_banner_path');
            }
        });
    }
};
