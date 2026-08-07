<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('business_listing_field_values', function (Blueprint $table) {
            $table->id();

            $table->foreignId('listing_id')
                ->constrained('business_listings')->cascadeOnDelete();
            $table->foreignId('field_definition_id')
                ->constrained('business_listing_field_definitions')->cascadeOnDelete();

            // Type-specific value columns (only one is populated per row,
            // determined by the field definition's type).
            $table->text('value_text')->nullable();          // text/email/select
            $table->decimal('value_number', 20, 4)->nullable(); // number
            $table->string('value_image_path', 255)->nullable(); // image

            $table->timestamps();

            // One value per (listing, field) pair.
            $table->unique(['listing_id', 'field_definition_id'], 'biz_field_values_unique');
            // Lookup support for select-value filtering. Partial-length index
            // keeps the index narrow; longer values still match via LIKE/=.
            $table->index('field_definition_id', 'biz_field_values_def_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('business_listing_field_values');
    }
};
