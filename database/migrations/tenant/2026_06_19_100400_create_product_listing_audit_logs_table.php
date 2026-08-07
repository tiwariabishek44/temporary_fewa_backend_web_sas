<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('product_listing_audit_logs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('product_listing_id')->constrained('product_listings')->cascadeOnDelete();
            $table->foreignId('actor_admin_id')->nullable()->constrained('admin_users')->nullOnDelete();
            $table->foreignId('actor_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('action', 40);
            $table->json('meta_json')->nullable();
            $table->timestamp('created_at')->nullable();
            $table->index(['product_listing_id', 'action']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('product_listing_audit_logs');
    }
};
