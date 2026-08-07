<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('files', function (Blueprint $table): void {
            $table->id();
            $table->string('disk', 50)->default('public');
            $table->string('path', 191)->unique();
            $table->string('original_name');
            $table->string('mime_type', 255);
            $table->unsignedBigInteger('size')->default(0);
            $table->enum('scope', ['public', 'private'])->default('public');
            $table->string('collection', 100)->nullable();
            $table->json('meta_json')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('admin_users')->nullOnDelete();
            $table->timestamps();

            $table->index('scope');
            $table->index(['collection', 'scope']);
            $table->index('created_by');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('files');
    }
};
