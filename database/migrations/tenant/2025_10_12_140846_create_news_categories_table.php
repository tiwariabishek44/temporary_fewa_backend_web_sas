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
        if (! Schema::hasTable('news_categories')) {
            Schema::create('news_categories', function (Blueprint $table): void {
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

        if (! Schema::hasTable('news_category_news')) {
            Schema::create('news_category_news', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('news_id')->constrained('news')->cascadeOnDelete();
                $table->foreignId('news_category_id')->constrained('news_categories')->cascadeOnDelete();
                $table->timestamps();

                $table->unique(['news_id', 'news_category_id'], 'news_category_unique');
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('news_category_news');
        Schema::dropIfExists('news_categories');
    }
};
