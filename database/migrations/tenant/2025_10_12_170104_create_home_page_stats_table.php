<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('home_page_stats', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('home_page_id')->constrained('home_pages')->cascadeOnDelete();
            $table->string('stat_value', 30);
            $table->string('description_en', 60)->nullable();
            $table->string('description_ne', 60)->nullable();
            $table->unsignedInteger('order_index')->default(100)->index();
            $table->boolean('is_active')->default(true)->index();
            $table->foreignId('created_by')->nullable()->constrained('admin_users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('admin_users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('home_page_stats');
    }
};
