<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('members', function (Blueprint $table): void {
            if (! Schema::hasColumn('members', 'profile_photo_path')) {
                $table->string('profile_photo_path')->nullable()->after('current_pricing_plan_id');
            }

            if (! Schema::hasColumn('members', 'profile_photo_file_id')) {
                $table->foreignId('profile_photo_file_id')
                    ->nullable()
                    ->after('profile_photo_path')
                    ->constrained('files')
                    ->nullOnDelete();
            }
        });

        DB::table('members')
            ->whereNull('profile_photo_path')
            ->update([
                'profile_photo_path' => 'placeholders/samle-profile-picture.jpeg',
            ]);
    }

    public function down(): void
    {
        Schema::table('members', function (Blueprint $table): void {
            if (Schema::hasColumn('members', 'profile_photo_file_id')) {
                $table->dropConstrainedForeignId('profile_photo_file_id');
            }

            if (Schema::hasColumn('members', 'profile_photo_path')) {
                $table->dropColumn('profile_photo_path');
            }
        });
    }
};
