<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ncda_business_directory_audit_logs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('listing_id')->constrained('ncda_business_listings')->cascadeOnDelete();
            $table->foreignId('actor_admin_id')->nullable()->constrained('admin_users')->nullOnDelete();
            $table->foreignId('actor_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->enum('action', ['unlisted', 'relisted', 'submitted', 'approved', 'rejected', 'member_edited', 'member_resubmitted', 'created_by_admin']);
            $table->json('meta_json')->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['listing_id', 'created_at'], 'ncda_biz_audit_listing_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ncda_business_directory_audit_logs');
    }
};
