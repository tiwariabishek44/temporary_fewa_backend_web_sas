<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('certificate_template_fields', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('template_id')->constrained('certificate_templates')->cascadeOnDelete();
            $table->string('key', 120);
            $table->string('label_en', 180)->nullable();
            $table->string('label_ne', 180)->nullable();
            $table->string('placeholder_en', 255)->nullable();
            $table->string('placeholder_ne', 255)->nullable();
            $table->enum('type', ['text_line', 'paragraph', 'date'])->default('text_line');
            $table->boolean('is_required')->default(true);
            $table->json('position_json')->nullable();
            $table->unsignedInteger('order_index')->default(0);
            $table->timestamps();

            $table->unique(['template_id', 'key']);
            $table->index(['template_id', 'order_index']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('certificate_template_fields');
    }
};
