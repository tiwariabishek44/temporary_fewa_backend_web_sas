<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('availability_network_fields', function (Blueprint $table) {
            $table->id();
            $table->foreignId('network_id')->constrained('availability_networks')->cascadeOnDelete();
            $table->string('key', 64); // snake_case, unique within a network
            $table->string('type', 20); // FieldType vocabulary (text, textarea, number, select, ...)
            $table->string('label_en', 160);
            $table->string('label_ne', 160)->nullable();
            $table->string('placeholder_en', 160)->nullable();
            $table->string('placeholder_ne', 160)->nullable();
            $table->string('help_en', 255)->nullable();
            $table->string('help_ne', 255)->nullable();
            $table->json('options_json')->nullable();      // [{value,label_en,label_ne}]
            $table->json('validation_json')->nullable();   // {min,max,regex}
            $table->json('settings_json')->nullable();      // file accept/max, date allowed calendars
            $table->json('conditional_json')->nullable();   // {source_key,operator,value}; null = always visible
            $table->boolean('is_required')->default(false);
            $table->unsignedSmallInteger('sort_order')->default(0)->index();
            $table->timestamps();
            $table->unique(['network_id', 'key'], 'availability_field_network_key_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('availability_network_fields');
    }
};
