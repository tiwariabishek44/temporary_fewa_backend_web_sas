<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Local levels: municipalities, rural municipalities, sub-metropolitan cities, metropolitan cities
        Schema::create('local_levels', function (Blueprint $table) {
            $table->id();
            $table->foreignId('district_id')->constrained()->cascadeOnDelete();
            $table->string('name_en', 160);
            $table->string('name_ne', 160)->nullable();
            $table->string('type')->nullable()->comment('municipality, rural_municipality, sub_metropolitan, metropolitan');
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index('district_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('local_levels');
    }
};
