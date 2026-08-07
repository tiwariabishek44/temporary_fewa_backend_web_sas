<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (! Schema::hasTable('notifications')) {
            Schema::create('notifications', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
                $table->string('topic', 100)->nullable();
                $table->string('type', 100);
                $table->string('title_en', 160)->nullable();
                $table->string('title_ne', 160)->nullable();
                $table->text('body_en')->nullable();
                $table->text('body_ne')->nullable();
                $table->string('link', 1024)->nullable();
                $table->unsignedInteger('channel_mask')->default(1);
                $table->dateTime('scheduled_at')->nullable();
                $table->dateTime('sent_at')->nullable();
                $table->foreignId('created_by')->nullable()->constrained('admin_users')->nullOnDelete();
                $table->timestamps();

                $table->index('user_id');
                $table->index('topic');
                $table->index('type');
                $table->index('scheduled_at');
                $table->index('sent_at');
            });
        }

        if (! Schema::hasTable('notification_jobs')) {
            Schema::create('notification_jobs', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('notification_id')->constrained('notifications')->cascadeOnDelete();
                $table->enum('channel', ['in_app', 'push', 'sms']);
                $table->enum('status', ['queued', 'succeeded', 'failed'])->default('queued');
                $table->text('provider_response')->nullable();
                $table->unsignedTinyInteger('attempts')->default(0);
                $table->dateTime('last_attempt_at')->nullable();
                $table->timestamps();

                $table->index('status');
                $table->index(['channel', 'status']);
            });
        }

        if (! Schema::hasTable('device_tokens')) {
            Schema::create('device_tokens', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('user_id')->constrained()->cascadeOnDelete();
                $table->enum('platform', ['android', 'ios', 'web']);
                $table->string('token', 500)->unique();
                $table->json('subscribed_topics')->nullable();
                $table->boolean('is_active')->default(true);
                $table->dateTime('last_seen_at')->nullable();
                $table->timestamps();

                $table->index('user_id');
                $table->index(['platform', 'is_active']);
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('device_tokens');
        Schema::dropIfExists('notification_jobs');
        Schema::dropIfExists('notifications');
    }
};
