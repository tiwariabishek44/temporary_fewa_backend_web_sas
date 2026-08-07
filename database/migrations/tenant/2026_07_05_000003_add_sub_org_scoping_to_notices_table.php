<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Task 7 (Sub-Orgs SP1 Phase A): scope `notices` by sub-organization.
     * Identical shape to Task 6's news migration — additive, un-backfilled:
     * sub_org_id stays NULL on existing rows, while share_scope backfills to
     * 'master_all' via its column default. See that migration's docblock for
     * the full rationale (no FK, NULL sub_org_id + 'master_all' share_scope
     * = legacy/master broadcast row, zero-impact since both are only read
     * under an active suborg context).
     */
    public function up(): void
    {
        Schema::table('notices', function (Blueprint $table): void {
            $table->unsignedBigInteger('sub_org_id')->nullable()->after('id')->index();
            $table->string('share_scope')->default('master_all')->after('sub_org_id');
            $table->json('share_targets')->nullable()->after('share_scope');
        });
    }

    public function down(): void
    {
        Schema::table('notices', function (Blueprint $table): void {
            $table->dropIndex(['sub_org_id']);
            $table->dropColumn(['sub_org_id', 'share_scope', 'share_targets']);
        });
    }
};
