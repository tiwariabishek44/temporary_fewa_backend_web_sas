<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('home_pages', function (Blueprint $table): void {
            $table->id();
            $table->string('who_title_en');
            $table->string('who_title_ne')->nullable();
            $table->string('who_subtitle_en')->nullable();
            $table->string('who_subtitle_ne')->nullable();
            $table->text('who_description_en')->nullable();
            $table->text('who_description_ne')->nullable();
            $table->string('who_image_path')->nullable();
            $table->string('who_image_alt_en')->nullable();
            $table->string('who_image_alt_ne')->nullable();
            $table->string('president_title_en')->nullable();
            $table->string('president_title_ne')->nullable();
            $table->string('president_subtitle_en')->nullable();
            $table->string('president_subtitle_ne')->nullable();
            $table->text('president_body_en')->nullable();
            $table->text('president_body_ne')->nullable();
            $table->string('president_photo_path')->nullable();
            $table->string('president_name_en')->nullable();
            $table->string('president_name_ne')->nullable();
            $table->string('president_position_en')->nullable();
            $table->string('president_position_ne')->nullable();
            $table->string('associates_title_en')->nullable();
            $table->string('associates_title_ne')->nullable();
            $table->string('associates_subtitle_en')->nullable();
            $table->string('associates_subtitle_ne')->nullable();
            $table->string('latest_news_title_en')->nullable();
            $table->string('latest_news_title_ne')->nullable();
            $table->string('latest_news_cta_en')->nullable();
            $table->string('latest_news_cta_ne')->nullable();
            $table->unsignedTinyInteger('latest_news_limit')->default(3);
            $table->boolean('is_published')->default(true);
            $table->foreignId('created_by')->nullable()->constrained('admin_users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('admin_users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('home_pages');
    }
};
