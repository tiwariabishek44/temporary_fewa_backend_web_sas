<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Enforce a unique gateway transaction reference on `payments`.
 *
 * `txn_ref` holds the eSewa transaction_uuid (and any future gateway ref). A
 * unique constraint makes a replayed/double-fired verify callback impossible to
 * turn into a second payment row for the same transaction, backing the
 * application-level idempotency guard in EsewaController::verify().
 *
 * `txn_ref` is nullable and MySQL/InnoDB permits multiple NULLs under a UNIQUE
 * index, so manual-slip and admin-override payments (txn_ref = NULL) are
 * unaffected — only real gateway refs are de-duplicated.
 *
 * The original create migration added a plain (non-unique) index; a UNIQUE index
 * fully covers those lookups, so we replace it rather than keep both.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Defensive pre-check: adding a UNIQUE index over data that already
        // contains duplicate non-null txn_ref values fails mid-migration with a
        // cryptic 1062 duplicate-key error (and aborts tenants:migrate for the
        // whole fleet). Detect duplicates first and abort with an actionable
        // message. We do NOT auto-delete rows — the correct rows are a
        // data-reconciliation decision for the operator.
        $duplicates = DB::table('payments')
            ->select('txn_ref', DB::raw('COUNT(*) as occurrences'))
            ->whereNotNull('txn_ref')
            ->groupBy('txn_ref')
            ->having('occurrences', '>', 1)
            ->orderByDesc('occurrences')
            ->get();

        if ($duplicates->isNotEmpty()) {
            $sample = $duplicates->take(5)
                ->map(fn ($row) => "{$row->txn_ref} ({$row->occurrences}x)")
                ->implode(', ');

            throw new \RuntimeException(
                'Cannot add a UNIQUE index on payments.txn_ref: '.$duplicates->count().
                ' transaction reference(s) already appear more than once (e.g. '.$sample.'). '.
                'Reconcile the duplicate gateway references first (do NOT blindly delete payment rows), '.
                'then re-run this migration.'
            );
        }

        Schema::table('payments', function (Blueprint $table) {
            // Drop the redundant non-unique index (payments_txn_ref_index) added
            // by the create migration; the unique index below supersedes it.
            $table->dropIndex(['txn_ref']);
            $table->unique('txn_ref');
        });
    }

    public function down(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            $table->dropUnique(['txn_ref']);
            $table->index('txn_ref');
        });
    }
};
