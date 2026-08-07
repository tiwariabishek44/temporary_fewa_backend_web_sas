<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('legal_documents')) {
            return;
        }

        Schema::create('legal_documents', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('legal_category_id')
                ->constrained('legal_categories')
                ->restrictOnDelete();
            $table->string('slug', 200)->unique();
            $table->string('title_en', 250);
            $table->string('title_ne', 250);
            $table->longText('body_en')->nullable();
            $table->longText('body_ne')->nullable();
            $table->enum('status', ['draft', 'published'])->default('draft');
            $table->date('effective_from')->nullable();
            $table->timestamp('published_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('admin_users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('admin_users')->nullOnDelete();
            $table->timestamps();

            $table->index('status');
            $table->index('published_at');
            $table->index('effective_from');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('legal_documents');
    }
};
