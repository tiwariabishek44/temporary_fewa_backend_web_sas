<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // Optional 3:2 cover/banner image for a public form. Mirrors the ad-banner
    // pattern (AdBanner.image_file_id → files): the image is a File model row on
    // the public disk, referenced by a nullable FK. nullOnDelete so deleting the
    // underlying file just clears the banner rather than blocking the delete.
    public function up(): void
    {
        Schema::table('forms', function (Blueprint $table): void {
            $table->foreignId('banner_file_id')
                ->nullable()
                ->after('member_match_field_id')
                ->constrained('files')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('forms', function (Blueprint $table): void {
            $table->dropForeign(['banner_file_id']);
            $table->dropColumn('banner_file_id');
        });
    }
};
