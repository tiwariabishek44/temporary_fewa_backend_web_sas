<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::connection('central')->create('sdui_layouts', function (Blueprint $table): void {
            $table->id();
            $table->string('key')->unique();
            $table->string('name');
            $table->string('description')->nullable();
            $table->string('status')->default('draft'); // draft | published
            $table->unsignedInteger('version')->default(1);
            $table->timestamps();
        });

        Schema::connection('central')->create('sdui_layout_nav', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('layout_id')->constrained('sdui_layouts')->cascadeOnDelete();
            $table->unsignedInteger('position')->default(0);
            $table->string('tab_id');
            $table->string('label')->nullable();
            $table->timestamps();
            $table->unique(['layout_id', 'tab_id']);
            $table->index(['layout_id', 'position']);
        });

        Schema::connection('central')->create('sdui_layout_sections', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('layout_id')->constrained('sdui_layouts')->cascadeOnDelete();
            $table->string('surface')->default('home');
            $table->unsignedInteger('position')->default(0);
            $table->string('widget_tag');
            $table->json('config')->nullable();
            $table->timestamps();
            $table->index(['layout_id', 'surface', 'position']);
        });
    }

    public function down(): void
    {
        Schema::connection('central')->dropIfExists('sdui_layout_sections');
        Schema::connection('central')->dropIfExists('sdui_layout_nav');
        Schema::connection('central')->dropIfExists('sdui_layouts');
    }
};
