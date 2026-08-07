<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('availability_submissions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('network_id')->constrained('availability_networks')->cascadeOnDelete();
            $table->string('business_source', 64);
            $table->unsignedBigInteger('business_id');
            $table->unsignedBigInteger('user_id')->nullable(); // business owner who submitted
            $table->string('business_name', 180);              // denormalized snapshot
            $table->unsignedBigInteger('province_id')->nullable();
            $table->unsignedBigInteger('district_id')->nullable();
            $table->unsignedBigInteger('local_level_id')->nullable();
            $table->boolean('is_available')->nullable();        // PUBLISHED value; null until first approval
            $table->json('custom_fields')->nullable();          // PUBLISHED custom field values
            $table->json('pending')->nullable();                // {is_available, custom_fields} awaiting approval
            // status: pending = awaiting first/next moderation; approved = live; rejected = returned to owner
            $table->enum('status', ['pending', 'approved', 'rejected'])->default('pending');
            $table->boolean('is_published')->default(false);
            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->unsignedBigInteger('approved_by')->nullable();
            $table->timestamp('rejected_at')->nullable();
            $table->unsignedBigInteger('rejected_by')->nullable();
            $table->string('reject_reason', 500)->nullable();
            $table->timestamps();

            $table->unique(['network_id', 'business_source', 'business_id'], 'availability_sub_network_biz_unique');
            $table->index(['network_id', 'is_published', 'is_available', 'district_id'], 'availability_sub_map_idx');
            $table->index(['network_id', 'status'], 'availability_sub_queue_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('availability_submissions');
    }
};
