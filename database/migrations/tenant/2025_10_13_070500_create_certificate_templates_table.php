<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('certificate_templates', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 120);
            $table->string('slug', 120)->unique();
            $table->boolean('is_default')->default(false);
            $table->unsignedInteger('width')->default(1200);
            $table->unsignedInteger('height')->default(1600);
            $table->foreignId('logo_file_id')->nullable()->constrained('files')->nullOnDelete();
            $table->foreignId('background_file_id')->nullable()->constrained('files')->nullOnDelete();
            $table->foreignId('seal_file_id')->nullable()->constrained('files')->nullOnDelete();
            $table->foreignId('chief_secretary_file_id')->nullable()->constrained('files')->nullOnDelete();
            $table->foreignId('president_file_id')->nullable()->constrained('files')->nullOnDelete();
            $table->json('header_config')->nullable();
            $table->json('title_config')->nullable();
            $table->json('body_config')->nullable();
            $table->json('footer_config')->nullable();
            $table->json('options_json')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('admin_users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('admin_users')->nullOnDelete();
            $table->timestamps();

            $table->index('is_default');
            $table->index(['created_by', 'updated_by']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('certificate_templates');
    }
};
