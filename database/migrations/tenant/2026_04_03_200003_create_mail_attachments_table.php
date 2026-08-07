<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mail_attachments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('mail_message_id')
                ->constrained('mail_messages')
                ->cascadeOnDelete();
            $table->string('filename');
            $table->string('mime_type', 100);
            $table->unsignedBigInteger('size_bytes');
            $table->string('storage_path', 500); // Relative to storage/app/private/mail-attachments/
            $table->timestamps();

            $table->index('mail_message_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mail_attachments');
    }
};
