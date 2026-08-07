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
        Schema::create('membership_import_batches', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('admin_user_id')->constrained('admin_users')->cascadeOnDelete();
            $table->string('source_filename');
            $table->string('stored_disk', 64)->default('local');
            $table->string('stored_path');
            $table->unsignedInteger('total_rows')->default(0);
            $table->unsignedInteger('success_count')->default(0);
            $table->unsignedInteger('failure_count')->default(0);
            $table->enum('status', ['pending', 'processing', 'completed', 'failed'])->default('pending')->index();
            $table->json('error_report')->nullable();
            $table->timestamp('processed_at')->nullable();
            $table->timestamps();

            $table->index('admin_user_id', 'membership_import_batches_admin_index');
        });

        Schema::create('membership_import_rows', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('batch_id')->constrained('membership_import_batches')->cascadeOnDelete();
            $table->unsignedInteger('row_number');
            $table->json('payload')->nullable();
            $table->enum('status', ['pending', 'succeeded', 'failed'])->default('pending')->index();
            $table->json('errors')->nullable();
            $table->timestamps();

            $table->index(['batch_id', 'row_number'], 'membership_import_rows_batch_row_index');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('membership_import_rows');
        Schema::dropIfExists('membership_import_batches');
    }
};
