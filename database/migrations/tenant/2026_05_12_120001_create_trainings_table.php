<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('trainings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('training_category_id')
                ->constrained('training_categories')
                ->restrictOnDelete();

            $table->string('title_en', 200);
            $table->string('title_ne', 200)->nullable();
            $table->string('slug', 220)->unique();

            $table->string('summary_en', 500)->nullable();
            $table->string('summary_ne', 500)->nullable();
            $table->text('description_en')->nullable();
            $table->text('description_ne')->nullable();

            $table->string('cover_image_path')->nullable();

            $table->enum('access_tier', ['public', 'registered', 'member'])->default('member');

            $table->foreignId('certificate_template_id')
                ->nullable()
                ->constrained('certificate_templates')
                ->nullOnDelete();

            $table->boolean('is_published')->default(false);
            $table->timestamp('published_at')->nullable();

            $table->unsignedInteger('order_index')->default(0);

            $table->softDeletes();
            $table->timestamps();

            $table->index(['is_published', 'published_at']);
            $table->index(['access_tier', 'is_published']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('trainings');
    }
};
