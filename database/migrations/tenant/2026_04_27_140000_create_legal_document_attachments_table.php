<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('legal_document_attachments')) {
            return;
        }

        if (! Schema::hasTable('legal_documents') || ! Schema::hasTable('files')) {
            return;
        }

        Schema::create('legal_document_attachments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('legal_document_id')->constrained('legal_documents')->cascadeOnDelete();
            $table->foreignId('file_id')->constrained('files')->cascadeOnDelete();
            $table->string('caption_en', 200)->nullable();
            $table->string('caption_ne', 200)->nullable();
            $table->unsignedSmallInteger('order_index')->default(0);
            $table->timestamps();

            $table->index(['legal_document_id', 'order_index']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('legal_document_attachments');
    }
};
