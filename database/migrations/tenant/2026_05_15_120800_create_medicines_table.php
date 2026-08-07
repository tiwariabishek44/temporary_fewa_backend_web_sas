<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('medicines', function (Blueprint $table) {
            $table->id();
            $table->string('name', 255);
            $table->string('slug', 255)->unique();
            $table->string('strength', 100);
            $table->text('description')->nullable();

            $table->foreignId('form_id')->constrained('medicine_forms')->restrictOnDelete();
            $table->foreignId('pack_size_id')->constrained('pack_sizes')->restrictOnDelete();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->foreignId('generic_id')->constrained('generics')->restrictOnDelete();

            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
            $table->softDeletes();

            $table->index(['company_id', 'is_active']);
            $table->index(['generic_id', 'is_active']);
            $table->index(['form_id', 'is_active']);
            $table->fullText('name');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('medicines');
    }
};
