<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Task 19c (Sub-Orgs SP1 Phase B): scope `ad_banners` (the `AdBanner`
     * model, config/module key `ad_banner`) by sub-organization. Identical
     * shape to Task 14's events migration -- additive, un-backfilled:
     * sub_org_id stays NULL on existing rows, while share_scope backfills to
     * 'master_all' via its column default. `ad_banner_dismissals` /
     * `ad_banner_events` (per-device dismissal + impression/click/dismiss
     * tracking rows) need no scoping of their own -- they're analytics rows
     * tied to an already-gated `AdBanner` via `ad_banner_id`, not authored
     * content, matching EventAttachment/MediaItem's "child inherits from
     * parent" treatment.
     */
    public function up(): void
    {
        Schema::table('ad_banners', function (Blueprint $table): void {
            $table->unsignedBigInteger('sub_org_id')->nullable()->after('id')->index();
            $table->string('share_scope')->default('master_all')->after('sub_org_id');
            $table->json('share_targets')->nullable()->after('share_scope');
        });
    }

    public function down(): void
    {
        Schema::table('ad_banners', function (Blueprint $table): void {
            $table->dropIndex(['sub_org_id']);
            $table->dropColumn(['sub_org_id', 'share_scope', 'share_targets']);
        });
    }
};
