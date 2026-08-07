<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('id_card_templates', function (Blueprint $table): void {
            $table->foreignId('president_signature_file_id')
                ->nullable()
                ->after('logo_file_id')
                ->constrained('files')
                ->nullOnDelete();

            $table->foreignId('secretary_signature_file_id')
                ->nullable()
                ->after('president_signature_file_id')
                ->constrained('files')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('id_card_templates', function (Blueprint $table): void {
            $table->dropForeign(['president_signature_file_id']);
            $table->dropForeign(['secretary_signature_file_id']);
            $table->dropColumn(['president_signature_file_id', 'secretary_signature_file_id']);
        });
    }
};
