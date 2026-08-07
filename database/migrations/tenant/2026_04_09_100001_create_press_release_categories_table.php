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
        if (! Schema::hasTable('press_release_categories')) {
            Schema::create('press_release_categories', function (Blueprint $table): void {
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

        if (! Schema::hasTable('pr_category_pr')) {
            Schema::create('pr_category_pr', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('press_release_id')->constrained('press_releases')->cascadeOnDelete();
                $table->foreignId('press_release_category_id')->constrained('press_release_categories', indexName: 'pr_cat_pr_cat_id_fk')->cascadeOnDelete();
                $table->timestamps();

                $table->unique(['press_release_id', 'press_release_category_id'], 'pr_category_unique');
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('pr_category_pr');
        Schema::dropIfExists('press_release_categories');
    }
};
