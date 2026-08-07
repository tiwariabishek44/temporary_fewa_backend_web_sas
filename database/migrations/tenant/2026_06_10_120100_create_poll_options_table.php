<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('poll_options')) {
            Schema::create('poll_options', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('poll_id')->constrained('polls')->cascadeOnDelete();
                $table->string('label');
                $table->unsignedInteger('sort_order')->default(0);
                $table->timestamps();

                $table->index('poll_id');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('poll_options');
    }
};
