<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('document_types', function (Blueprint $table): void {
            $table->id();
            $table->string('key')->unique();
            $table->string('name_en');
            $table->string('name_ne')->nullable();
            $table->text('instructions_en')->nullable();
            $table->text('instructions_ne')->nullable();
            $table->boolean('is_required')->default(true);
            $table->json('allowed_mime')->nullable();
            $table->unsignedInteger('max_size_kb')->default(2048);
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('document_types');
    }
};
