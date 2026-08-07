<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('project_types')) {
            return;
        }

        Schema::create('project_types', function (Blueprint $table): void {
            $table->id();
            $table->string('label_en', 150);
            $table->string('label_ne', 150)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index('is_active');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('project_types');
    }
};
