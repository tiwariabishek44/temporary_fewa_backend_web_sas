<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('business_listing_field_definitions', function (Blueprint $table) {
            $table->id();

            $table->string('key', 64)->unique();
            $table->string('label_en', 160);
            $table->string('label_ne', 160);

            // text | number | email | select | image
            $table->enum('type', ['text', 'number', 'email', 'select', 'image']);

            $table->boolean('is_required')->default(false);
            $table->boolean('is_public')->default(true);

            // For type=select: [{value, label_en, label_ne}, ...]
            $table->json('options_json')->nullable();

            $table->unsignedInteger('sort_order')->default(0);
            $table->foreignId('created_by')->nullable()
                ->constrained('admin_users')->nullOnDelete();

            $table->timestamps();

            $table->index('sort_order', 'biz_field_defs_sort_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('business_listing_field_definitions');
    }
};
