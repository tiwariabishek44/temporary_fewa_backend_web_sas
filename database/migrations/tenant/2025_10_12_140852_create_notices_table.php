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
        if (Schema::hasTable('notices')) {
            return;
        }

        Schema::create('notices', function (Blueprint $table): void {
            $table->id();
            $table->string('title_en', 200);
            $table->string('title_ne', 200)->nullable();
            $table->longText('body_en')->nullable();
            $table->longText('body_ne')->nullable();
            $table->dateTime('valid_from')->nullable();
            $table->dateTime('valid_to')->nullable();
            $table->enum('publish_status', ['draft', 'published', 'archived'])->default('draft');
            $table->unsignedInteger('channel_mask')->default(3);
            $table->timestamp('published_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('admin_users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('admin_users')->nullOnDelete();
            $table->timestamps();

            $table->index('publish_status');
            $table->index('valid_from');
            $table->index('valid_to');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('notices');
    }
};
