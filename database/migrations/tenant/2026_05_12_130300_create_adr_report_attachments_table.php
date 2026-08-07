<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('adr_report_attachments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('adr_report_id')->constrained('adr_reports')->cascadeOnDelete();
            $table->string('disk', 20)->default('private');
            $table->string('path', 255);
            $table->string('original_name', 255);
            $table->string('mime_type', 100);
            $table->unsignedInteger('size_bytes');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('adr_report_attachments');
    }
};
