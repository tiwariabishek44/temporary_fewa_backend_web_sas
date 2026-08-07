<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (Schema::hasTable('press_release_attachments')) {
            return;
        }

        if (! Schema::hasTable('press_releases') || ! Schema::hasTable('files')) {
            return;
        }

        Schema::create('press_release_attachments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('press_release_id')->constrained('press_releases')->cascadeOnDelete();
            $table->foreignId('file_id')->constrained('files')->cascadeOnDelete();
            $table->string('caption_en', 200)->nullable();
            $table->string('caption_ne', 200)->nullable();
            $table->unsignedSmallInteger('order_index')->default(0);
            $table->timestamps();

            $table->index(['press_release_id', 'order_index']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('press_release_attachments');
    }
};
