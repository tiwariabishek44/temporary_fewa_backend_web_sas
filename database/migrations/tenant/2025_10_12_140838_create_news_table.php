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
        if (Schema::hasTable('news')) {
            return;
        }

        Schema::create('news', function (Blueprint $table): void {
            $table->id();
            $table->string('title_en', 200);
            $table->string('title_ne', 200)->nullable();
            $table->string('slug', 220)->unique();
            $table->text('summary_en')->nullable();
            $table->text('summary_ne')->nullable();
            $table->longText('body_en')->nullable();
            $table->longText('body_ne')->nullable();
            $table->foreignId('hero_media_id')->nullable()->constrained('files')->nullOnDelete();
            $table->enum('publish_status', ['draft', 'published', 'archived'])->default('draft');
            $table->boolean('is_featured')->default(false);
            $table->timestamp('published_at')->nullable();
            $table->foreignId('author_id')->nullable()->constrained('admin_users')->nullOnDelete();
            $table->timestamps();

            $table->index(['publish_status', 'published_at']);
            $table->index(['is_featured', 'published_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('news');
    }
};
