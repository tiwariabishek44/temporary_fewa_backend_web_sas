<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('generic_indication', function (Blueprint $table) {
            $table->id();
            $table->foreignId('generic_id')->constrained('generics')->cascadeOnDelete();
            $table->foreignId('indication_id')->constrained('indications')->cascadeOnDelete();
            $table->enum('type', ['indication', 'contra_indication'])->default('indication');
            $table->timestamps();

            $table->unique(['generic_id', 'indication_id', 'type'], 'generic_indication_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('generic_indication');
    }
};
