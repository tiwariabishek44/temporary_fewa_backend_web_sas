<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('availability_networks', function (Blueprint $table) {
            $table->id();
            $table->string('slug', 180)->unique();
            $table->string('title_en', 160);
            $table->string('title_ne', 160)->nullable();
            $table->text('description_en')->nullable();
            $table->text('description_ne')->nullable();
            // draft = never public; published = live; closed = taken down (both non-published 404 publicly)
            $table->enum('status', ['draft', 'published', 'closed'])->default('draft')->index();
            // which business-directory adapter this network draws from (see BusinessSourceResolver)
            $table->string('business_source', 64)->default('business_listings');
            $table->unsignedBigInteger('banner_file_id')->nullable();
            $table->json('settings')->nullable(); // {color_scale, mode: counts|binary, show_not_available}
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('availability_networks');
    }
};
