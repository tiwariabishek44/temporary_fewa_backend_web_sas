<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateTenantsTable extends Migration
{
    public function up(): void
    {
        Schema::create('tenants', function (Blueprint $table) {
            $table->string('id')->primary();

            // Organization info
            $table->string('name');
            $table->string('slug', 100)->unique();

            // Status lifecycle
            $table->enum('status', ['active', 'suspended', 'trial', 'pending_deletion'])->default('trial');
            $table->timestamp('trial_ends_at')->nullable();
            $table->timestamp('suspended_at')->nullable();
            $table->text('suspended_reason')->nullable();
            $table->timestamp('deletion_requested_at')->nullable();
            $table->timestamp('deletion_scheduled_at')->nullable();

            // Tenant admin info
            $table->string('admin_email');
            $table->string('admin_name');

            // Configuration
            $table->json('enabled_modules')->nullable();
            $table->json('settings')->nullable();

            // Storage tracking
            $table->unsignedBigInteger('storage_used_bytes')->default(0);

            // stancl data column (for internal use)
            $table->json('data')->nullable();

            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tenants');
    }
}
