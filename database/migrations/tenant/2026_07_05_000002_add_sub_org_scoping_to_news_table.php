<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Task 6 (Sub-Orgs SP1 Phase A): scope `news` by sub-organization.
     * Additive, un-backfilled — every pre-existing row keeps sub_org_id
     * NULL (no manual backfill needed), while share_scope/share_targets
     * backfill via their column defaults: share_scope to 'master_all'
     * (NOT NULL DEFAULT 'master_all') and share_targets to NULL. Both are
     * zero-impact for legacy rows since BelongsToSubOrg / SharesContent /
     * ContentSharingGate only read them under an active suborg context, and
     * sub_org_id = NULL + share_scope = 'master_all' is treated as "master,
     * broadcast to all" (see NewsSubOrgScopingTest's legacy-row test).
     * Intentionally NOT a foreign key: `sub_orgs` rows can be
     * reassigned/pruned independently, matching the no-FK precedent set by
     * 2026_07_03_000004_add_sub_org_id_to_admin_users_table.php.
     */
    public function up(): void
    {
        Schema::table('news', function (Blueprint $table): void {
            $table->unsignedBigInteger('sub_org_id')->nullable()->after('id')->index();
            $table->string('share_scope')->default('master_all')->after('sub_org_id');
            $table->json('share_targets')->nullable()->after('share_scope');
        });
    }

    public function down(): void
    {
        Schema::table('news', function (Blueprint $table): void {
            $table->dropIndex(['sub_org_id']);
            $table->dropColumn(['sub_org_id', 'share_scope', 'share_targets']);
        });
    }
};
