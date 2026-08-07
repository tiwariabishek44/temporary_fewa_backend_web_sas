<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('activities', function (Blueprint $table) {
            $table->id();
            $table->foreignId('activity_category_id')->nullable()
                ->constrained('activity_categories')->nullOnDelete();
            $table->string('title_en', 200);
            $table->string('title_ne', 200)->nullable();
            $table->string('slug', 220)->unique();
            $table->longText('description_en')->nullable();
            $table->longText('description_ne')->nullable();
            $table->date('event_date')->nullable();
            $table->foreignId('banner_file_id')->nullable()
                ->constrained('files')->nullOnDelete();
            $table->boolean('is_published')->default(false)->index();
            $table->boolean('is_example')->default(false)->index();
            $table->unsignedInteger('sort_order')->default(0)->index();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('activities');
    }
};
