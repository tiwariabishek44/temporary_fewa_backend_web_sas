<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('professional_field_definitions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('professional_category_id')
                ->constrained('professional_categories')
                ->cascadeOnDelete();
            $table->string('key', 64);
            $table->string('label_en', 150);
            $table->string('label_ne', 150)->nullable();
            $table->enum('type', [
                'text', 'textarea', 'number', 'date',
                'select', 'multiselect', 'file', 'image',
            ]);
            $table->json('options')->nullable();
            $table->boolean('required')->default(false);
            $table->boolean('public_visible')->default(true);
            $table->unsignedSmallInteger('position')->default(0);
            $table->timestamps();

            $table->unique(['professional_category_id', 'key'], 'prof_field_defs_category_key_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('professional_field_definitions');
    }
};
