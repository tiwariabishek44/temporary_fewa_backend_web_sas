<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Adds public-storage File FK columns for the professional's identity images:
     *   - `photo_file_id`  → square 1:1 profile picture
     *   - `cover_file_id`  → 16:9 cover banner
     *
     * Both are nullable FKs into `files` (scope=public) and use nullOnDelete so a
     * professional row survives a File row being removed. The legacy free-text
     * `photo_path` column (from the create migration) is intentionally KEPT as a
     * non-destructive fallback for the profile photo accessor.
     *
     * Public storage mirrors BusinessListing (the analogous public directory):
     * the professionals directory is public, so these images are served via the
     * public disk URL rather than a signed private route.
     */
    public function up(): void
    {
        Schema::table('professionals', function (Blueprint $table) {
            // Grouped right after the legacy `photo_path` fallback column.
            $table->foreignId('photo_file_id')->nullable()->after('photo_path')->constrained('files')->nullOnDelete();
            $table->foreignId('cover_file_id')->nullable()->after('photo_file_id')->constrained('files')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('professionals', function (Blueprint $table) {
            $table->dropConstrainedForeignId('photo_file_id');
            $table->dropConstrainedForeignId('cover_file_id');
        });
    }
};
