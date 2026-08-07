<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Turn `medicines` (which IS the Brand table — it requires a company and carries
 * strength/pack) into a contributable, moderated record.
 *
 * The moderation columns mirror `BusinessListing`'s
 * (2026_05_10_160000_extend_business_listings_for_moderation) exactly, so the
 * Submissions queue can share the shape used by every other moderated entity in
 * this codebase.
 *
 * BACKFILL: every existing row becomes status=published / source=admin, so
 * nothing already in the catalog disappears the moment scopePublished() lands on
 * the public and API read paths.
 *
 * `created_by_business_id` is deliberately NOT a foreign key. NCDA — the only
 * tenant with this module (`only_tenants: ['ncda']`) — runs the business
 * directory FORK (`ncda_business_listings`); the generic `business_listings` is
 * a different table. An FK to either one makes the other unrecordable. The
 * (id, source) pair is resolved through App\Support\Availability\
 * BusinessSourceResolver, exactly as `availability_submissions` already does.
 * (Spec §5.4 said "FK nullable"; amended 2026-07-14.)
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('medicines', function (Blueprint $table) {
            $table->enum('status', ['draft', 'pending', 'published', 'rejected'])
                ->default('draft')
                ->after('is_active');

            $table->enum('source', ['seed', 'admin', 'member'])
                ->default('admin')
                ->after('status');

            // Unconstrained pair — see class docblock.
            $table->unsignedBigInteger('created_by_business_id')->nullable()->after('source');
            $table->string('created_by_business_source', 64)->nullable()->after('created_by_business_id');

            // Moderation columns — same shape as business_listings.
            $table->timestamp('submitted_at')->nullable()->after('created_by_business_source');
            $table->timestamp('approved_at')->nullable()->after('submitted_at');
            $table->foreignId('approved_by')->nullable()->after('approved_at')
                ->constrained('admin_users')->nullOnDelete();
            $table->timestamp('rejected_at')->nullable()->after('approved_by');
            $table->foreignId('rejected_by')->nullable()->after('rejected_at')
                ->constrained('admin_users')->nullOnDelete();
            $table->text('reject_reason')->nullable()->after('rejected_by');

            $table->index(['status', 'is_active'], 'medicines_status_active_idx');
            $table->index(['created_by_business_id', 'created_by_business_source'], 'medicines_creator_business_idx');
        });

        // Everything already in the catalog was put there by an admin and is live.
        // Without this backfill scopePublished() would empty the public catalog.
        DB::table('medicines')->update([
            'status' => 'published',
            'source' => 'admin',
        ]);
    }

    public function down(): void
    {
        Schema::table('medicines', function (Blueprint $table) {
            $table->dropForeign(['approved_by']);
            $table->dropForeign(['rejected_by']);
            $table->dropIndex('medicines_status_active_idx');
            $table->dropIndex('medicines_creator_business_idx');
            $table->dropColumn([
                'status',
                'source',
                'created_by_business_id',
                'created_by_business_source',
                'submitted_at',
                'approved_at',
                'approved_by',
                'rejected_at',
                'rejected_by',
                'reject_reason',
            ]);
        });
    }
};
