<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payments', function (Blueprint $table): void {
            $table->index('method', 'payments_method_index');
            $table->index('source', 'payments_source_index');
            $table->index('reviewed_at', 'payments_reviewed_at_index');
        });

        Schema::table('invoices', function (Blueprint $table): void {
            $table->index('paid_at', 'invoices_paid_at_index');
        });
    }

    public function down(): void
    {
        Schema::table('payments', function (Blueprint $table): void {
            $table->dropIndex('payments_method_index');
            $table->dropIndex('payments_source_index');
            $table->dropIndex('payments_reviewed_at_index');
        });

        Schema::table('invoices', function (Blueprint $table): void {
            $table->dropIndex('invoices_paid_at_index');
        });
    }
};
