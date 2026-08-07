<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('home_page_associates', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('home_page_id')->constrained('home_pages')->cascadeOnDelete();
            $table->string('name_en');
            $table->string('name_ne')->nullable();
            $table->string('logo_path');
            $table->string('logo_alt_en')->nullable();
            $table->string('logo_alt_ne')->nullable();
            $table->string('link_url')->nullable();
            $table->unsignedInteger('order_index')->default(100)->index();
            $table->boolean('is_active')->default(true)->index();
            $table->foreignId('created_by')->nullable()->constrained('admin_users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('admin_users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('home_page_associates');
    }
};
