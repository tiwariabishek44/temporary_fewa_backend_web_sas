<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::connection('central')->create('signup_requests', function (Blueprint $table) {
            $table->uuid('id')->primary();

            // Form payload
            $table->string('organization_name');
            $table->string('admin_name');
            $table->string('admin_email');
            $table->string('admin_phone')->nullable();
            $table->string('chosen_subdomain', 100);
            $table->unsignedBigInteger('chosen_plan_id')->nullable();
            $table->string('locale', 5)->default('en');

            // Verification
            $table->string('verification_token', 80)->unique();
            $table->enum('status', ['pending_verification', 'verified', 'expired', 'rejected'])
                ->default('pending_verification');
            $table->timestamp('verified_at')->nullable();
            $table->timestamp('expires_at');

            // Hand-off to tenant
            $table->string('tenant_id')->nullable();
            $table->string('login_token', 80)->nullable()->unique();
            $table->timestamp('login_token_expires_at')->nullable();
            $table->timestamp('login_token_used_at')->nullable();

            // Abuse signals
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();

            $table->timestamps();

            $table->foreign('chosen_plan_id')->references('id')->on('plans')->nullOnDelete();
            $table->foreign('tenant_id')->references('id')->on('tenants')->nullOnDelete();

            $table->index(['status', 'expires_at']);
            $table->index('admin_email');
            $table->index('chosen_subdomain');
        });
    }

    public function down(): void
    {
        Schema::connection('central')->dropIfExists('signup_requests');
    }
};
