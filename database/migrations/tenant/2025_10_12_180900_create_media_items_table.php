<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('media_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('media_album_id')->constrained('media_albums')->cascadeOnDelete();
            $table->foreignId('file_id')->constrained('files')->cascadeOnDelete();
            $table->string('title_en')->nullable();
            $table->string('title_ne')->nullable();
            $table->text('caption_en')->nullable();
            $table->text('caption_ne')->nullable();
            $table->unsignedInteger('order_index')->default(100);
            $table->boolean('is_active')->default(true);
            $table->foreignId('created_by')->nullable()->constrained('admin_users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('admin_users')->nullOnDelete();
            $table->timestamps();

            $table->index(['media_album_id', 'order_index', 'id']);
            $table->index('is_active');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('media_items');
    }
};
