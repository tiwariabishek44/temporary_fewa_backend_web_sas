<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Areas are manually managed subdivisions within a local level (wards, toles, etc.)
        Schema::create('areas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('local_level_id')->constrained()->cascadeOnDelete();
            $table->string('name_en', 160);
            $table->string('name_ne', 160)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index('local_level_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('areas');
    }
};
