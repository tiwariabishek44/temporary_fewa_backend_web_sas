<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('member_type_entries')) {
            Schema::create('member_type_entries', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('member_type_id')
                    ->constrained('member_types')
                    ->cascadeOnDelete();
                $table->json('values')->nullable();
                $table->string('photo_path')->nullable();
                $table->unsignedBigInteger('photo_file_id')->nullable();
                $table->foreignId('member_id')
                    ->nullable()
                    ->constrained('members')
                    ->nullOnDelete();
                $table->unsignedInteger('order_index')->default(0);
                $table->enum('publish_status', ['draft', 'published', 'archived'])->default('draft');
                $table->timestamp('published_at')->nullable();
                $table->boolean('is_active')->default(true);
                $table->unsignedBigInteger('created_by')->nullable();
                $table->unsignedBigInteger('updated_by')->nullable();
                $table->timestamps();

                $table->index(['member_type_id', 'publish_status', 'order_index'], 'mte_type_status_order_idx');
                $table->index('member_id');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('member_type_entries');
    }
};
