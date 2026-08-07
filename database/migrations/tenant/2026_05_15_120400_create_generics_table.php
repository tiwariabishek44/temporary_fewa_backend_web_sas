<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('generics', function (Blueprint $table) {
            $table->id();
            $table->string('name', 255)->unique();
            $table->string('slug', 255)->unique();
            $table->foreignId('therapeutic_id')->nullable()->constrained('therapeutics')->nullOnDelete();

            $table->text('description')->nullable();
            $table->text('adult_dose')->nullable();
            $table->text('child_dose')->nullable();
            $table->text('renal_dose')->nullable();
            $table->text('side_effects')->nullable();
            $table->text('precautions')->nullable();
            $table->text('administration')->nullable();
            $table->text('mode_of_action')->nullable();

            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();

            $table->index('therapeutic_id');
            $table->fullText('name');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('generics');
    }
};
