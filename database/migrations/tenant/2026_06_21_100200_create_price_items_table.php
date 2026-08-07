<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('price_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('price_category_id')->nullable()
                ->constrained('price_categories')->nullOnDelete();
            $table->string('name_en', 200);
            $table->string('name_ne', 200)->nullable();
            $table->string('brand', 120)->nullable();
            $table->string('pack_size', 60)->nullable();
            $table->decimal('price_stockist', 12, 2)->nullable();
            $table->decimal('price_distributor', 12, 2)->nullable();
            $table->decimal('price_wholesale', 12, 2)->nullable();
            $table->decimal('price_retail', 12, 2)->nullable();
            $table->decimal('price_mrp', 12, 2)->nullable();
            $table->boolean('is_active')->default(true)->index();
            $table->unsignedInteger('sort_order')->default(0)->index();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('price_items');
    }
};
