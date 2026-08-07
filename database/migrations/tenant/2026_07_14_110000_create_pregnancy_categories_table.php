<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * FDA-style pregnancy risk grades, imported from DIMS `pregnancy.json`.
 *
 * `code` is the natural key the DIMS importer upserts on (values are the FDA
 * grades plus DIMS' combination grades: "A", "B", ... "X", "A+B", "C+D",
 * "Not Classified"). It is UNIQUE so a re-run can never duplicate a grade.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pregnancy_categories', function (Blueprint $table) {
            $table->id();
            $table->string('code', 32)->unique();
            $table->text('note')->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['is_active', 'sort_order']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pregnancy_categories');
    }
};
