<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ad_banners', function (Blueprint $table): void {
            $table->id();
            $table->string('title', 160)->nullable()->comment('Internal label, not user-visible');
            $table->foreignId('image_file_id')->constrained('files')->restrictOnDelete();
            $table->string('redirect_url', 1024)->comment('Normalized, always starts with https://');
            $table->dateTime('show_from')->nullable()->index();
            $table->dateTime('show_until')->nullable()->index();
            $table->boolean('is_active')->default(true);

            // Multi-page targeting; values from AdBanner::PAGES
            $table->json('target_pages')->comment('JSON array of page slugs: home, members, news, notice, events');
            $table->boolean('show_as_overlay')->default(false)->comment('Show as overlay poster on first visit');

            $table->boolean('show_on_web')->default(true);
            $table->boolean('show_on_mobile')->default(true);

            $table->unsignedInteger('click_count')->default(0);
            $table->unsignedInteger('impression_count')->default(0);
            $table->unsignedInteger('dismiss_count')->default(0);
            $table->dateTime('last_clicked_at')->nullable();
            $table->dateTime('last_impression_at')->nullable();
            $table->dateTime('last_dismissed_at')->nullable();

            $table->foreignId('created_by')->nullable()->constrained('admin_users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('admin_users')->nullOnDelete();
            $table->timestamps();

            $table->index(['is_active', 'show_from', 'show_until'], 'ad_banners_active_window_idx');
            $table->index(['show_as_overlay', 'is_active'], 'ad_banners_overlay_active_idx');
        });

        Schema::create('ad_banner_dismissals', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('ad_banner_id')->constrained('ad_banners')->cascadeOnDelete();
            $table->string('device_id', 64)->comment('sha256 of raw device id + tenant secret');
            $table->dateTime('dismissed_at');
            $table->timestamps();

            $table->unique(['ad_banner_id', 'device_id'], 'ad_banner_dismissals_unique');
            $table->index('device_id');
        });

        Schema::create('ad_banner_events', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('ad_banner_id')->constrained('ad_banners')->cascadeOnDelete();
            $table->enum('event_type', ['impression', 'click', 'dismiss']);
            $table->string('page', 32)->nullable()->comment('Page slug or "overlay"');
            $table->string('device_id', 64)->nullable();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('ip', 45)->nullable();
            $table->string('user_agent', 500)->nullable();
            $table->dateTime('created_at')->useCurrent();

            $table->index(['ad_banner_id', 'event_type', 'created_at'], 'ad_banner_events_banner_type_time_idx');
            $table->index(['event_type', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ad_banner_events');
        Schema::dropIfExists('ad_banner_dismissals');
        Schema::dropIfExists('ad_banners');
    }
};
