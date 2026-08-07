<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Append-only audit log for admin actions on business listings (unlist /
 * relist / field add / field remove). Mirrors the AlertAuditLog pattern.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('business_directory_audit_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('listing_id')
                ->constrained('business_listings')->cascadeOnDelete();
            $table->foreignId('actor_admin_id')->nullable()
                ->constrained('admin_users')->nullOnDelete();

            $table->enum('action', ['unlisted', 'relisted', 'field_added', 'field_removed']);
            $table->json('meta_json')->nullable();

            // Append-only: no updated_at.
            $table->timestamp('created_at')->useCurrent();

            $table->index(['listing_id', 'created_at'], 'biz_audit_listing_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('business_directory_audit_logs');
    }
};
