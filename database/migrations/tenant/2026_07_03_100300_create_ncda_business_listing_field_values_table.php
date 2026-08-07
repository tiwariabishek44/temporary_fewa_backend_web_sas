<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ncda_business_listing_field_values', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('listing_id')->constrained('ncda_business_listings')->cascadeOnDelete();
            $table->foreignId('field_definition_id')->constrained('ncda_business_listing_field_definitions')->cascadeOnDelete();
            $table->text('value_text')->nullable();
            $table->decimal('value_number', 20, 4)->nullable();
            $table->string('value_image_path', 255)->nullable();
            $table->timestamps();
            $table->unique(['listing_id', 'field_definition_id'], 'ncda_biz_field_values_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ncda_business_listing_field_values');
    }
};
