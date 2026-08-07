<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('home_page_banners', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('home_page_id')->constrained('home_pages')->cascadeOnDelete();
            $table->string('title_en')->nullable();
            $table->string('title_ne')->nullable();
            $table->string('image_path');
            $table->string('image_alt_en')->nullable();
            $table->string('image_alt_ne')->nullable();
            $table->string('click_url')->nullable();
            $table->unsignedMediumInteger('weight')->default(100);
            $table->unsignedInteger('order_index')->default(100);
            $table->boolean('is_active')->default(true)->index();
            $table->foreignId('created_by')->nullable()->constrained('admin_users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('admin_users')->nullOnDelete();
            $table->timestamps();

            $table->index(['home_page_id', 'order_index']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('home_page_banners');
    }
};
