<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('adr_reports', function (Blueprint $table) {
            $table->foreignId('medicine_id')->nullable()->after('id')
                ->constrained('medicines')->nullOnDelete();
            $table->index('medicine_id');
        });

        if (Schema::hasTable('recall_reports')) {
            Schema::table('recall_reports', function (Blueprint $table) {
                $table->foreignId('medicine_id')->nullable()->after('id')
                    ->constrained('medicines')->nullOnDelete();
                $table->index('medicine_id');
            });
        }
    }

    public function down(): void
    {
        Schema::table('adr_reports', function (Blueprint $table) {
            $table->dropForeign(['medicine_id']);
            $table->dropColumn('medicine_id');
        });

        if (Schema::hasTable('recall_reports')) {
            Schema::table('recall_reports', function (Blueprint $table) {
                $table->dropForeign(['medicine_id']);
                $table->dropColumn('medicine_id');
            });
        }
    }
};
