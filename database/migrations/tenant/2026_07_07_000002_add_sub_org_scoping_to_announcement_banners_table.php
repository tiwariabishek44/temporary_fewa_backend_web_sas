<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Task 19b (Sub-Orgs SP1 Phase B): scope `announcement_banners` (the
     * `AnnouncementBanner` model, config/module key `announcement_banner`)
     * by sub-organization. Identical shape to Task 14's events migration --
     * additive, un-backfilled: sub_org_id stays NULL on existing rows, while
     * share_scope backfills to 'master_all' via its column default.
     */
    public function up(): void
    {
        Schema::table('announcement_banners', function (Blueprint $table): void {
            $table->unsignedBigInteger('sub_org_id')->nullable()->after('id')->index();
            $table->string('share_scope')->default('master_all')->after('sub_org_id');
            $table->json('share_targets')->nullable()->after('share_scope');
        });
    }

    public function down(): void
    {
        Schema::table('announcement_banners', function (Blueprint $table): void {
            $table->dropIndex(['sub_org_id']);
            $table->dropColumn(['sub_org_id', 'share_scope', 'share_targets']);
        });
    }
};
