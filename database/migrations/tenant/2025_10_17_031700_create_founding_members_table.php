<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('founding_members')) {
            return;
        }

        Schema::create('founding_members', function (Blueprint $table): void {
            $table->id();
            $table->string('full_name_en');
            $table->string('full_name_ne')->nullable();
            $table->string('photo_path')->nullable();
            $table->text('bio_en')->nullable();
            $table->text('bio_ne')->nullable();
            $table->unsignedInteger('order_index')->default(100);
            $table->boolean('is_active')->default(true);
            $table->enum('publish_status', ['draft', 'published', 'archived'])->default('draft')->index();
            $table->timestamp('published_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('admin_users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('admin_users')->nullOnDelete();
            $table->timestamps();

            $table->index(['is_active', 'order_index']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('founding_members');
    }
};
