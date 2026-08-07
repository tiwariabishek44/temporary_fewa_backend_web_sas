<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('invoices', function (Blueprint $table): void {
            if (! Schema::hasColumn('invoices', 'renewal_for_membership_id')) {
                $table->foreignId('renewal_for_membership_id')
                    ->nullable()
                    ->after('membership_term_id')
                    ->constrained('memberships')
                    ->nullOnDelete();
            }

            if (! Schema::hasColumn('invoices', 'scheduled_for')) {
                $table->timestamp('scheduled_for')->nullable()->after('issued_at');
            }
        });
    }

    public function down(): void
    {
        Schema::table('invoices', function (Blueprint $table): void {
            if (Schema::hasColumn('invoices', 'scheduled_for')) {
                $table->dropColumn('scheduled_for');
            }

            if (Schema::hasColumn('invoices', 'renewal_for_membership_id')) {
                $table->dropConstrainedForeignId('renewal_for_membership_id');
            }
        });
    }
};
