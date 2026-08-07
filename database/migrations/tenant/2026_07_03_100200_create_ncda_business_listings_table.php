<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ncda_business_listings', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('business_name', 160);
            $table->string('slug', 180)->unique();
            $table->string('phone_primary', 32);
            $table->foreignId('province_id')->nullable()->constrained();
            $table->foreignId('district_id')->nullable()->constrained();
            $table->foreignId('local_level_id')->nullable()->constrained();
            $table->foreignId('category_id')->nullable()->constrained('ncda_business_categories')->nullOnDelete();
            $table->decimal('gps_lat', 10, 7)->nullable();
            $table->decimal('gps_lng', 10, 7)->nullable();
            $table->string('banner_path', 255)->nullable();
            $table->string('profile_image_path', 255)->nullable();
            $table->enum('status', ['pending', 'active', 'rejected', 'unlisted'])->default('pending');
            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->foreignId('approved_by')->nullable()->constrained('admin_users')->nullOnDelete();
            $table->timestamp('rejected_at')->nullable();
            $table->foreignId('rejected_by')->nullable()->constrained('admin_users')->nullOnDelete();
            $table->text('reject_reason')->nullable();
            $table->timestamp('unlisted_at')->nullable();
            $table->foreignId('unlisted_by')->nullable()->constrained('admin_users')->nullOnDelete();
            $table->string('unlist_reason', 255)->nullable();
            $table->timestamps();

            $table->unique('user_id', 'ncda_biz_listings_user_unique');
            $table->index(['status', 'created_at'], 'ncda_biz_listings_status_idx');
            $table->index(['province_id', 'district_id', 'local_level_id'], 'ncda_biz_listings_location_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ncda_business_listings');
    }
};
