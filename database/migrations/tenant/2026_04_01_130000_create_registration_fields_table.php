<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('registration_fields', function (Blueprint $table) {
            $table->id();
            $table->string('code', 120)->unique();
            // field_type: text, number, email, phone, date, select, radio, checkbox
            $table->string('field_type', 30);
            $table->string('label_en', 200);
            $table->string('label_ne', 200)->nullable();
            $table->string('placeholder_en', 200)->nullable();
            $table->string('placeholder_ne', 200)->nullable();
            $table->text('help_text_en')->nullable();
            $table->text('help_text_ne')->nullable();
            // For select/radio/checkbox: [{value, label_en, label_ne}, ...]
            $table->json('options')->nullable();
            // e.g. {"min":1, "max":32, "regex":"..."}
            $table->json('validation_rules')->nullable();
            $table->unsignedInteger('order_index')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['is_active', 'order_index']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('registration_fields');
    }
};
