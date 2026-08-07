<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('form_fields', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('form_id')->constrained('forms')->cascadeOnDelete();
            $table->string('key'); // snake_case, unique per form (the answers JSON map key)
            // type enum: text|textarea|number|email|phone|url|date|select|radio|checkbox|file|location|image
            $table->string('type', 20);
            $table->string('label_en');
            $table->string('label_ne')->nullable();
            $table->string('placeholder_en')->nullable();
            $table->string('placeholder_ne')->nullable();
            $table->string('help_en')->nullable();
            $table->string('help_ne')->nullable();
            $table->json('options_json')->nullable();      // choice fields: [{value,label_en,label_ne}]
            $table->json('validation_json')->nullable();    // {required,min,max,regex,...}
            $table->boolean('is_required')->default(false);
            $table->json('settings_json')->nullable();       // file:{accept[],max_kb,multiple} location:{deepest_level} image:{aspect_ratio}
            $table->integer('sort_order')->default(0);       // gaps of 10 for insert flexibility
            $table->timestamps();

            $table->unique(['form_id', 'key']);
            $table->index(['form_id', 'sort_order']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('form_fields');
    }
};
