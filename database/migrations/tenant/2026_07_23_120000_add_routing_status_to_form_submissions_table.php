<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A visible, admin-facing outcome for the "form feeds membership" auto-router
 * (FormSubmissionObserver → FormMembershipRouter). Previously a routing failure
 * or skip was swallowed (log only) — the applicant saw success but no request
 * was created and the admin had no signal. These columns surface the outcome on
 * the SubmissionsTable so an admin can see (and act on) a drop.
 *
 * routing_status: null (not a membership form / not yet processed) | routed |
 *   deduped | skipped_not_configured | skipped_no_identity | error
 * routing_note: short human detail (incl. an error id for correlation with logs)
 *
 * RED-TIER: tenant migration; runs across EVERY tenant DB on deploy.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('form_submissions', function (Blueprint $table): void {
            if (! Schema::hasColumn('form_submissions', 'routing_status')) {
                $table->string('routing_status')->nullable()->after('submitted_at');
            }
            if (! Schema::hasColumn('form_submissions', 'routing_note')) {
                $table->text('routing_note')->nullable()->after('routing_status');
            }
        });
    }

    public function down(): void
    {
        Schema::table('form_submissions', function (Blueprint $table): void {
            if (Schema::hasColumn('form_submissions', 'routing_note')) {
                $table->dropColumn('routing_note');
            }
            if (Schema::hasColumn('form_submissions', 'routing_status')) {
                $table->dropColumn('routing_status');
            }
        });
    }
};
