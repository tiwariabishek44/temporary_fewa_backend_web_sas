<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payments', function (Blueprint $table): void {
            if (! Schema::hasColumn('payments', 'receipt_file_id')) {
                $table->foreignId('receipt_file_id')
                    ->nullable()
                    ->after('slip_file_id')
                    ->constrained('files')
                    ->nullOnDelete();
            }

            if (! Schema::hasColumn('payments', 'status_last_checked_at')) {
                $table->timestamp('status_last_checked_at')
                    ->nullable()
                    ->after('reviewed_at');
            }
        });

        Schema::table('invoices', function (Blueprint $table): void {
            if (! Schema::hasColumn('invoices', 'pdf_file_id')) {
                $table->foreignId('pdf_file_id')
                    ->nullable()
                    ->after('manual_payment_note')
                    ->constrained('files')
                    ->nullOnDelete();
            }
        });
    }

    public function down(): void
    {
        Schema::table('payments', function (Blueprint $table): void {
            if (Schema::hasColumn('payments', 'receipt_file_id')) {
                $table->dropForeign(['receipt_file_id']);
                $table->dropColumn('receipt_file_id');
            }

            if (Schema::hasColumn('payments', 'status_last_checked_at')) {
                $table->dropColumn('status_last_checked_at');
            }
        });

        Schema::table('invoices', function (Blueprint $table): void {
            if (Schema::hasColumn('invoices', 'pdf_file_id')) {
                $table->dropForeign(['pdf_file_id']);
                $table->dropColumn('pdf_file_id');
            }
        });
    }
};
