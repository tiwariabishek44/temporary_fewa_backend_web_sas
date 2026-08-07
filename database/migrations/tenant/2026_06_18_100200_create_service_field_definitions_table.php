<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('service_field_definitions', function (Blueprint $table) {
            $table->id();
            $table->string('key', 64);
            $table->string('label_en', 160);
            $table->string('label_ne', 160)->nullable();
            // types: text, textarea, number, date, select, multiselect, boolean
            $table->enum('type', ['text', 'textarea', 'number', 'date', 'select', 'multiselect', 'boolean']);
            $table->json('options')->nullable(); // [{value,label_en,label_ne}] for select/multiselect
            $table->boolean('required')->default(false);
            $table->boolean('is_default')->default(false); // seeded default field (still deletable)
            $table->unsignedSmallInteger('sort_order')->default(0)->index();
            $table->timestamps();
            $table->unique('key', 'service_field_defs_key_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('service_field_definitions');
    }
};
