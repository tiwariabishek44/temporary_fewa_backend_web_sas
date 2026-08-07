<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('about_pages', function (Blueprint $table): void {
            $table->id();
            $table->string('banner_title_en');
            $table->string('banner_title_ne')->nullable();
            $table->string('banner_subtitle_en')->nullable();
            $table->string('banner_subtitle_ne')->nullable();
            $table->string('banner_image_path')->nullable();
            $table->string('story_title_en');
            $table->string('story_title_ne')->nullable();
            $table->longText('story_body_en');
            $table->longText('story_body_ne')->nullable();
            $table->string('story_image_path')->nullable();
            $table->string('story_image_alt_en')->nullable();
            $table->string('story_image_alt_ne')->nullable();
            $table->boolean('is_published')->default(true);
            $table->foreignId('created_by')->nullable()->constrained('admin_users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('admin_users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('about_page_mottoes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('about_page_id')->constrained('about_pages')->cascadeOnDelete();
            $table->string('title_en');
            $table->string('title_ne')->nullable();
            $table->text('description_en');
            $table->text('description_ne')->nullable();
            $table->unsignedInteger('order_index')->default(100)->index();
            $table->boolean('is_active')->default(true);
            $table->foreignId('created_by')->nullable()->constrained('admin_users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('admin_users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('about_page_values', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('about_page_id')->constrained('about_pages')->cascadeOnDelete();
            $table->string('value_en');
            $table->string('value_ne')->nullable();
            $table->unsignedInteger('order_index')->default(100)->index();
            $table->boolean('is_active')->default(true);
            $table->foreignId('created_by')->nullable()->constrained('admin_users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('admin_users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('about_page_faqs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('about_page_id')->constrained('about_pages')->cascadeOnDelete();
            $table->string('question_en');
            $table->string('question_ne')->nullable();
            $table->text('answer_en');
            $table->text('answer_ne')->nullable();
            $table->unsignedInteger('order_index')->default(100)->index();
            $table->boolean('is_active')->default(true);
            $table->foreignId('created_by')->nullable()->constrained('admin_users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('admin_users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('privacy_policy_pages', function (Blueprint $table): void {
            $table->id();
            $table->string('banner_title_en');
            $table->string('banner_title_ne')->nullable();
            $table->string('banner_subtitle_en')->nullable();
            $table->string('banner_subtitle_ne')->nullable();
            $table->string('banner_image_path')->nullable();
            $table->boolean('is_published')->default(true);
            $table->foreignId('created_by')->nullable()->constrained('admin_users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('admin_users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('privacy_policy_sections', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('privacy_policy_page_id')->constrained('privacy_policy_pages')->cascadeOnDelete();
            $table->string('title_en');
            $table->string('title_ne')->nullable();
            $table->longText('body_en');
            $table->longText('body_ne')->nullable();
            $table->unsignedInteger('order_index')->default(100)->index();
            $table->boolean('is_active')->default(true);
            $table->foreignId('created_by')->nullable()->constrained('admin_users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('admin_users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('terms_pages', function (Blueprint $table): void {
            $table->id();
            $table->string('banner_title_en');
            $table->string('banner_title_ne')->nullable();
            $table->string('banner_subtitle_en')->nullable();
            $table->string('banner_subtitle_ne')->nullable();
            $table->string('banner_image_path')->nullable();
            $table->boolean('is_published')->default(true);
            $table->foreignId('created_by')->nullable()->constrained('admin_users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('admin_users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('terms_sections', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('terms_page_id')->constrained('terms_pages')->cascadeOnDelete();
            $table->string('title_en');
            $table->string('title_ne')->nullable();
            $table->longText('body_en');
            $table->longText('body_ne')->nullable();
            $table->unsignedInteger('order_index')->default(100)->index();
            $table->boolean('is_active')->default(true);
            $table->foreignId('created_by')->nullable()->constrained('admin_users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('admin_users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('contact_pages', function (Blueprint $table): void {
            $table->id();
            $table->string('banner_title_en');
            $table->string('banner_title_ne')->nullable();
            $table->string('banner_subtitle_en')->nullable();
            $table->string('banner_subtitle_ne')->nullable();
            $table->string('banner_image_path')->nullable();
            $table->string('intro_title_en')->nullable();
            $table->string('intro_title_ne')->nullable();
            $table->text('intro_body_en')->nullable();
            $table->text('intro_body_ne')->nullable();
            $table->string('form_heading_en')->nullable();
            $table->string('form_heading_ne')->nullable();
            $table->text('form_description_en')->nullable();
            $table->text('form_description_ne')->nullable();
            $table->string('form_success_message_en')->nullable();
            $table->string('form_success_message_ne')->nullable();
            $table->decimal('map_latitude', 11, 8)->nullable();
            $table->decimal('map_longitude', 11, 8)->nullable();
            $table->unsignedTinyInteger('map_zoom')->nullable();
            $table->boolean('is_published')->default(true);
            $table->foreignId('created_by')->nullable()->constrained('admin_users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('admin_users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('contact_page_details', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('contact_page_id')->constrained('contact_pages')->cascadeOnDelete();
            $table->string('label_en');
            $table->string('label_ne')->nullable();
            $table->string('value_en');
            $table->string('value_ne')->nullable();
            $table->unsignedInteger('order_index')->default(100)->index();
            $table->boolean('is_active')->default(true);
            $table->foreignId('created_by')->nullable()->constrained('admin_users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('admin_users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('contact_messages', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('email');
            $table->text('message');
            $table->string('ip_address', 45)->nullable();
            $table->timestamp('submitted_at')->useCurrent();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('contact_messages');
        Schema::dropIfExists('contact_page_details');
        Schema::dropIfExists('contact_pages');
        Schema::dropIfExists('terms_sections');
        Schema::dropIfExists('terms_pages');
        Schema::dropIfExists('privacy_policy_sections');
        Schema::dropIfExists('privacy_policy_pages');
        Schema::dropIfExists('about_page_faqs');
        Schema::dropIfExists('about_page_values');
        Schema::dropIfExists('about_page_mottoes');
        Schema::dropIfExists('about_pages');
    }
};
