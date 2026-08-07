<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Idempotent: imported tenant DBs may already carry the column.
        if (Schema::hasColumn('price_items', 'image_file_id')) {
            return;
        }

        Schema::table('price_items', function (Blueprint $table) {
            // Nullable FK → files; the product image. Detach (set null) when the
            // file row is removed so the price item survives.
            $table->foreignId('image_file_id')
                ->nullable()
                ->after('pack_size')
                ->constrained('files')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        if (! Schema::hasColumn('price_items', 'image_file_id')) {
            return;
        }

        Schema::table('price_items', function (Blueprint $table) {
            $table->dropConstrainedForeignId('image_file_id');
        });
    }
};
