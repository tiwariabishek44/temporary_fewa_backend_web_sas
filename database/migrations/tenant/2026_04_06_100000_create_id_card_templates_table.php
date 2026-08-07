<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('id_card_templates', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 120);
            $table->string('slug', 120)->unique();
            $table->string('preset_key', 60);
            $table->boolean('is_default')->default(false);
            $table->unsignedInteger('width')->default(1012);
            $table->unsignedInteger('height')->default(638);
            $table->boolean('has_back')->default(false);
            $table->foreignId('logo_file_id')->nullable()->constrained('files')->nullOnDelete();
            $table->string('primary_color', 7)->nullable();
            $table->string('secondary_color', 7)->nullable();
            $table->string('accent_color', 7)->nullable();
            $table->json('back_config')->nullable();
            $table->json('options_json')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('admin_users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('admin_users')->nullOnDelete();
            $table->timestamps();

            $table->index('is_default');
            $table->index('preset_key');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('id_card_templates');
    }
};
