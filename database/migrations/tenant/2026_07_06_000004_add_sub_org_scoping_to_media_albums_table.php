<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Task 17 (Sub-Orgs SP1 Phase B): scope `media_albums` by sub-organization.
     * Identical shape to Tasks 14-16's events/press_releases/activities
     * migrations -- additive, un-backfilled: sub_org_id stays NULL on
     * existing rows, while share_scope backfills to 'master_all' via its
     * column default (see 2026_07_05_000002_add_sub_org_scoping_to_news_table
     * .php's docblock for the full rationale). `media_items` intentionally
     * gets NO own sub_org_id -- a suborg's photos are only reachable by
     * loading their owning `media_albums` row, which is already gated by
     * this migration (matching `event_attachments`' treatment under Event).
     */
    public function up(): void
    {
        Schema::table('media_albums', function (Blueprint $table): void {
            $table->unsignedBigInteger('sub_org_id')->nullable()->after('id')->index();
            $table->string('share_scope')->default('master_all')->after('sub_org_id');
            $table->json('share_targets')->nullable()->after('share_scope');
        });
    }

    public function down(): void
    {
        Schema::table('media_albums', function (Blueprint $table): void {
            $table->dropIndex(['sub_org_id']);
            $table->dropColumn(['sub_org_id', 'share_scope', 'share_targets']);
        });
    }
};
