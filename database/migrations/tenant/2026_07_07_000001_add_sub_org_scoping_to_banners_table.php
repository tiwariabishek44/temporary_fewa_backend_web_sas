<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Task 19a (Sub-Orgs SP1 Phase B): scope `banners` (the `Banner` model,
     * admin screen "App Slider", config/module key `app_slider` -- NOT
     * `banner`, see Banner.php's docblock) by sub-organization. Identical
     * shape to Task 14's events migration -- additive, un-backfilled:
     * sub_org_id stays NULL on existing rows, while share_scope backfills to
     * 'master_all' via its column default. `banner_slot_assignments` (the
     * placement join table) needs no scoping of its own -- it just points at
     * an already-gated `Banner` row.
     */
    public function up(): void
    {
        Schema::table('banners', function (Blueprint $table): void {
            $table->unsignedBigInteger('sub_org_id')->nullable()->after('id')->index();
            $table->string('share_scope')->default('master_all')->after('sub_org_id');
            $table->json('share_targets')->nullable()->after('share_scope');
        });
    }

    public function down(): void
    {
        Schema::table('banners', function (Blueprint $table): void {
            $table->dropIndex(['sub_org_id']);
            $table->dropColumn(['sub_org_id', 'share_scope', 'share_targets']);
        });
    }
};
