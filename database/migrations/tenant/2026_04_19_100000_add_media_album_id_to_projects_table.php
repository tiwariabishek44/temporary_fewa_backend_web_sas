<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('projects') || Schema::hasColumn('projects', 'media_album_id')) {
            return;
        }

        Schema::table('projects', function (Blueprint $table): void {
            $table->foreignId('media_album_id')
                ->nullable()
                ->after('description')
                ->constrained('media_albums')
                ->nullOnDelete();

            $table->index('media_album_id');
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('projects') || ! Schema::hasColumn('projects', 'media_album_id')) {
            return;
        }

        Schema::table('projects', function (Blueprint $table): void {
            $table->dropForeign(['media_album_id']);
            $table->dropIndex(['media_album_id']);
            $table->dropColumn('media_album_id');
        });
    }
};
