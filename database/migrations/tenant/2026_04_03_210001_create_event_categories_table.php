<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (! Schema::hasTable('event_categories')) {
            Schema::create('event_categories', function (Blueprint $table): void {
                $table->id();
                $table->string('name_en', 150);
                $table->string('name_ne', 150)->nullable();
                $table->string('slug', 160)->unique();
                $table->unsignedInteger('order_index')->default(100);
                $table->boolean('is_active')->default(true);
                $table->timestamps();

                $table->index(['is_active', 'order_index']);
            });
        }

        if (! Schema::hasTable('event_category_event')) {
            Schema::create('event_category_event', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('event_id')->constrained('events')->cascadeOnDelete();
                $table->foreignId('event_category_id')->constrained('event_categories')->cascadeOnDelete();
                $table->timestamps();

                $table->unique(['event_id', 'event_category_id'], 'event_category_unique');
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('event_category_event');
        Schema::dropIfExists('event_categories');
    }
};
