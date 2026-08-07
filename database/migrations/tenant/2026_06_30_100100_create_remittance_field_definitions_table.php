<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('remittance_field_definitions', function (Blueprint $table) {
            $table->id();
            $table->string('key', 64);
            // scope: 'page' = the page-header singleton; 'entry' = repeating provider cards.
            $table->enum('scope', ['page', 'entry'])->default('entry')->index();
            $table->string('label_en', 160);
            $table->string('label_ne', 160)->nullable();
            // types: text, textarea, number, date, select, multiselect, boolean, image, url, color
            $table->enum('type', ['text', 'textarea', 'number', 'date', 'select', 'multiselect', 'boolean', 'image', 'url', 'color']);
            $table->json('options')->nullable();           // [{value,label_en,label_ne}] for select/multiselect
            $table->json('allowed_calendars')->nullable(); // only meaningful for date fields
            $table->boolean('required')->default(false);
            $table->boolean('is_default')->default(false); // seeded default field (still deletable)
            $table->unsignedSmallInteger('sort_order')->default(0)->index();
            $table->timestamps();
            // A key is unique WITHIN a scope, so the same key (e.g. note_ne) may
            // exist once for the page and once for an entry without colliding.
            $table->unique(['key', 'scope'], 'remittance_field_defs_key_scope_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('remittance_field_definitions');
    }
};
