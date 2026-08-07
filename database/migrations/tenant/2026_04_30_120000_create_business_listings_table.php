<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('business_listings', function (Blueprint $table) {
            $table->id();

            $table->foreignId('user_id')->constrained()->cascadeOnDelete();

            $table->string('business_name', 160);
            $table->string('slug', 180)->unique();
            $table->string('owner_name', 120);
            $table->string('phone_primary', 32);
            $table->string('phone_secondary', 32)->nullable();
            $table->string('email', 160)->nullable();

            $table->text('details_en')->nullable();
            $table->text('details_ne')->nullable();

            $table->foreignId('province_id')->constrained();
            $table->foreignId('district_id')->constrained();
            $table->foreignId('local_level_id')->constrained();
            $table->string('address_line', 255)->nullable();

            $table->decimal('gps_lat', 10, 7)->nullable();
            $table->decimal('gps_lng', 10, 7)->nullable();

            $table->string('banner_path', 255)->nullable();
            $table->string('profile_path', 255)->nullable();

            $table->enum('status', ['active', 'unlisted'])->default('active');
            $table->timestamp('unlisted_at')->nullable();
            $table->foreignId('unlisted_by')->nullable()
                ->constrained('admin_users')->nullOnDelete();
            $table->string('unlist_reason', 255)->nullable();

            $table->timestamps();

            $table->index(['status', 'created_at'], 'biz_listings_status_idx');
            $table->index(['province_id', 'district_id', 'local_level_id'], 'biz_listings_location_idx');
            $table->index(['user_id', 'status'], 'biz_listings_owner_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('business_listings');
    }
};
