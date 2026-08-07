<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ncda_business_categories', function (Blueprint $table): void {
            $table->id();
            $table->string('name_en', 120);
            $table->string('name_ne', 120);
            $table->string('slug', 140)->unique();
            $table->boolean('is_active')->default(true)->index();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ncda_business_categories');
    }
};
