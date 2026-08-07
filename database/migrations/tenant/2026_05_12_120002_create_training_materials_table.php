<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('training_materials', function (Blueprint $table) {
            $table->id();
            $table->foreignId('training_id')
                ->constrained('trainings')
                ->cascadeOnDelete();

            $table->enum('type', ['file', 'link']);
            $table->string('label_en', 200);
            $table->string('label_ne', 200)->nullable();

            $table->string('file_path')->nullable();
            $table->string('url', 2048)->nullable();

            $table->unsignedInteger('order_index')->default(0);
            $table->timestamps();

            $table->index(['training_id', 'order_index']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('training_materials');
    }
};
