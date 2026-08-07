<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('invoices', function (Blueprint $table): void {
            if (Schema::hasColumn('invoices', 'membership_id') && ! Schema::hasColumn('invoices', 'member_id')) {
                $table->renameColumn('membership_id', 'member_id');
            }
        });

        Schema::table('invoices', function (Blueprint $table): void {
            if (! Schema::hasColumn('invoices', 'membership_term_id')) {
                $table->foreignId('membership_term_id')->nullable()->after('member_id')->constrained('memberships')->nullOnDelete();
            }

            if (! Schema::hasColumn('invoices', 'invoice_type')) {
                $table->enum('invoice_type', ['initial', 'renewal'])->default('initial')->after('membership_term_id')->index();
            }

            if (! Schema::hasColumn('invoices', 'issued_by')) {
                $table->foreignId('issued_by')->nullable()->after('issued_at')->constrained('admin_users')->nullOnDelete();
            }

            if (! Schema::hasColumn('invoices', 'voided_at')) {
                $table->timestamp('voided_at')->nullable()->after('paid_at');
            }

            if (! Schema::hasColumn('invoices', 'voided_reason')) {
                $table->text('voided_reason')->nullable()->after('voided_at');
            }
        });
    }

    public function down(): void
    {
        Schema::table('invoices', function (Blueprint $table): void {
            if (Schema::hasColumn('invoices', 'voided_reason')) {
                $table->dropColumn('voided_reason');
            }

            if (Schema::hasColumn('invoices', 'voided_at')) {
                $table->dropColumn('voided_at');
            }

            if (Schema::hasColumn('invoices', 'issued_by')) {
                $table->dropForeign(['issued_by']);
                $table->dropColumn('issued_by');
            }

            if (Schema::hasColumn('invoices', 'invoice_type')) {
                $table->dropColumn('invoice_type');
            }

            if (Schema::hasColumn('invoices', 'membership_term_id')) {
                $table->dropForeign(['membership_term_id']);
                $table->dropColumn('membership_term_id');
            }
        });

        Schema::table('invoices', function (Blueprint $table): void {
            if (Schema::hasColumn('invoices', 'member_id') && ! Schema::hasColumn('invoices', 'membership_id')) {
                $table->renameColumn('member_id', 'membership_id');
            }
        });
    }
};
