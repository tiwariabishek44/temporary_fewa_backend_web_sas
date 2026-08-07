<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('plans', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('slug', 100)->unique();
            $table->text('description')->nullable();
            $table->decimal('price_monthly', 10, 2)->default(0);
            $table->decimal('price_yearly', 10, 2)->nullable();
            $table->string('currency', 3)->default('NPR');

            // Limits
            $table->unsignedInteger('max_members')->nullable(); // null = unlimited
            $table->unsignedInteger('max_admins')->nullable();
            $table->unsignedInteger('max_storage_gb')->nullable();
            $table->unsignedInteger('sms_quota_monthly')->default(0);
            $table->unsignedInteger('ai_calls_monthly')->default(0);

            // Feature toggles
            $table->json('included_modules');

            // Overage rates
            $table->decimal('sms_overage_rate', 6, 2)->default(0);
            $table->decimal('ai_overage_rate', 6, 2)->default(0);
            $table->decimal('storage_overage_rate', 6, 2)->default(0);

            $table->boolean('is_active')->default(true);
            $table->boolean('is_featured')->default(false);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('plans');
    }
};
