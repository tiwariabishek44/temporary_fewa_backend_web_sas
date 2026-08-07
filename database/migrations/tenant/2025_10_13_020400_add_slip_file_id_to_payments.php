<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payments', function (Blueprint $table): void {
            if (! Schema::hasColumn('payments', 'slip_file_id')) {
                $table->foreignId('slip_file_id')
                    ->nullable()
                    ->after('slip_path')
                    ->constrained('files')
                    ->nullOnDelete();
            }
        });
    }

    public function down(): void
    {
        Schema::table('payments', function (Blueprint $table): void {
            if (Schema::hasColumn('payments', 'slip_file_id')) {
                $table->dropConstrainedForeignId('slip_file_id');
            }
        });
    }
};
