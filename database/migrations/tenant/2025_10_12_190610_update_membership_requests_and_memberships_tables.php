<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('membership_requests', function (Blueprint $table): void {
            if (! Schema::hasColumn('membership_requests', 'requested_plan_id')) {
                $table->foreignId('requested_plan_id')
                    ->nullable()
                    ->after('membership_type_id')
                    ->constrained('pricing_plans')
                    ->nullOnDelete();
            }

            if (! Schema::hasColumn('membership_requests', 'status_changed_at')) {
                $table->timestamp('status_changed_at')->nullable()->after('status');
            }

            if (! Schema::hasColumn('membership_requests', 'awaiting_payment_at')) {
                $table->timestamp('awaiting_payment_at')->nullable()->after('payment_status');
            }

            if (! Schema::hasColumn('membership_requests', 'needs_more_info_reason')) {
                $table->text('needs_more_info_reason')->nullable()->after('review_notes');
            }
        });

        // Broaden the enum to a VARCHAR so we can store the new status values.
        DB::statement("ALTER TABLE membership_requests MODIFY COLUMN status VARCHAR(50) NOT NULL DEFAULT 'pending_review'");

        $statusMap = [
            'submitted' => 'pending_review',
            'under_review' => 'pending_review',
            'needs_payment' => 'awaiting_payment',
            'approved' => 'approved',
            'rejected' => 'rejected',
        ];

        foreach ($statusMap as $from => $to) {
            DB::table('membership_requests')
                ->where('status', $from)
                ->update([
                    'status' => $to,
                    'status_changed_at' => DB::raw('COALESCE(status_changed_at, NOW())'),
                ]);
        }

        Schema::table('memberships', function (Blueprint $table): void {
            if (! Schema::hasColumn('memberships', 'renewed_from_membership_id')) {
                $table->foreignId('renewed_from_membership_id')
                    ->nullable()
                    ->after('pricing_plan_id')
                    ->constrained('memberships')
                    ->nullOnDelete();
            }

            if (! Schema::hasColumn('memberships', 'grace_expires_at')) {
                $table->timestamp('grace_expires_at')->nullable()->after('term_end');
            }

            if (! Schema::hasColumn('memberships', 'term_generation_source')) {
                $table->string('term_generation_source', 50)->default('initial')->after('approved_at');
            }
        });

        Schema::table('memberships', function (Blueprint $table): void {
            $table->foreign('pricing_plan_id')
                ->references('id')
                ->on('pricing_plans')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        $reverseMap = [
            'pending_review' => 'submitted',
            'needs_more_info' => 'under_review',
            'awaiting_payment' => 'needs_payment',
            'approved' => 'approved',
            'rejected' => 'rejected',
        ];

        foreach ($reverseMap as $from => $to) {
            DB::table('membership_requests')
                ->where('status', $from)
                ->update(['status' => $to]);
        }

        DB::statement("ALTER TABLE membership_requests MODIFY COLUMN status ENUM('submitted','under_review','needs_payment','approved','rejected') NOT NULL DEFAULT 'submitted'");

        Schema::table('membership_requests', function (Blueprint $table): void {
            if (Schema::hasColumn('membership_requests', 'needs_more_info_reason')) {
                $table->dropColumn('needs_more_info_reason');
            }

            if (Schema::hasColumn('membership_requests', 'awaiting_payment_at')) {
                $table->dropColumn('awaiting_payment_at');
            }

            if (Schema::hasColumn('membership_requests', 'status_changed_at')) {
                $table->dropColumn('status_changed_at');
            }

            if (Schema::hasColumn('membership_requests', 'requested_plan_id')) {
                $table->dropConstrainedForeignId('requested_plan_id');
            }
        });

        Schema::table('memberships', function (Blueprint $table): void {
            if (Schema::hasColumn('memberships', 'term_generation_source')) {
                $table->dropColumn('term_generation_source');
            }

            if (Schema::hasColumn('memberships', 'grace_expires_at')) {
                $table->dropColumn('grace_expires_at');
            }

            if (Schema::hasColumn('memberships', 'renewed_from_membership_id')) {
                $table->dropConstrainedForeignId('renewed_from_membership_id');
            }

            $table->dropForeign(['pricing_plan_id']);
        });
    }
};
